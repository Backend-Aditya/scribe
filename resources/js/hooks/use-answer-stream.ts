import { useState } from 'react';
import { ask } from '@/routes';

export type Citation = {
    marker: number;
    chunk_id: string;
    document_title: string;
    heading: string;
    excerpt: string;
};

export type Answer = {
    text: string;
    citations: Citation[];
    from_cache: boolean;
    usage: { input_tokens: number; output_tokens: number };
};

function xsrfToken(): string {
    const cookie = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return cookie ? decodeURIComponent(cookie[1]) : '';
}

/**
 * Asks a question and exposes the answer while it is being written.
 */
export function useAnswerStream() {
    const [text, setText] = useState('');
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [streaming, setStreaming] = useState(false);

    function handleEvent(block: string): void {
        const event = block.match(/^event: (.*)$/m)?.[1];
        const data = block.match(/^data: (.*)$/m)?.[1];

        if (!event || !data) {
            return;
        }

        const payload = JSON.parse(data);

        if (event === 'delta') {
            setText((current) => current + payload.text);
        } else if (event === 'answer') {
            setAnswer(payload);
        } else if (event === 'error') {
            setText('');
            setError(payload.message);
        }
    }

    async function submit(question: string): Promise<void> {
        setText('');
        setAnswer(null);
        setError(null);
        setStreaming(true);

        try {
            const response = await fetch(ask.url(), {
                method: 'POST',
                headers: {
                    Accept: 'text/event-stream',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ question }),
            });

            if (!response.ok || !response.body) {
                const body = await response.json().catch(() => null);

                throw new Error(body?.message ?? 'The request failed.');
            }

            const reader = response.body
                .pipeThrough(new TextDecoderStream())
                .getReader();
            let buffer = '';

            for (;;) {
                const { done, value } = await reader.read();

                if (done) {
                    break;
                }

                const blocks = (buffer + value).split('\n\n');
                buffer = blocks.pop() ?? '';
                blocks.forEach(handleEvent);
            }
        } catch (exception) {
            setError(
                exception instanceof Error
                    ? exception.message
                    : 'The request failed.',
            );
        } finally {
            setStreaming(false);
        }
    }

    return { text, answer, error, streaming, submit };
}
