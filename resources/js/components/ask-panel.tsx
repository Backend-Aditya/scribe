import type { FormEvent } from 'react';
import { useState } from 'react';
import {
    AnswerText,
    MarkerNumber,
    markerColor,
} from '@/components/marked-text';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { useAnswerStream } from '@/hooks/use-answer-stream';
import { cn } from '@/lib/utils';

export function AskPanel() {
    const [question, setQuestion] = useState('');
    const { text, answer, error, streaming, submit } = useAnswerStream();

    function onSubmit(event: FormEvent): void {
        event.preventDefault();
        void submit(question);
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Ask your documents</CardTitle>
                <CardDescription>
                    Answers use only your documents and cite the passages they
                    rest on.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <form onSubmit={onSubmit} className="flex gap-2">
                    <Input
                        aria-label="Question"
                        placeholder="How long do refunds take?"
                        value={question}
                        onChange={(event) => setQuestion(event.target.value)}
                        maxLength={2000}
                        required
                    />
                    <Button type="submit" disabled={streaming}>
                        {streaming && <Spinner />}
                        Ask
                    </Button>
                </form>

                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}

                {text && (
                    <p
                        aria-live="polite"
                        aria-busy={streaming}
                        className="max-w-prose text-lg leading-relaxed whitespace-pre-wrap"
                    >
                        <AnswerText text={answer?.text ?? text} />
                    </p>
                )}

                {answer && answer.citations.length > 0 && (
                    <ol className="flex flex-col">
                        {answer.citations.map((citation) => (
                            <li
                                key={citation.chunk_id}
                                className="flex gap-3 border-t py-3 text-sm"
                            >
                                <MarkerNumber
                                    marker={citation.marker}
                                    className="self-start"
                                />
                                <div className="flex min-w-0 flex-col gap-1">
                                    <span className="font-medium">
                                        {citation.heading}
                                    </span>
                                    <p className="max-w-prose font-serif text-base leading-relaxed">
                                        <mark
                                            className={cn(
                                                'marked',
                                                markerColor(citation.marker),
                                            )}
                                        >
                                            {citation.excerpt}
                                        </mark>
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ol>
                )}

                {answer && (
                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                        {answer.from_cache && (
                            <Badge variant="secondary">From cache</Badge>
                        )}
                        <span>
                            {(
                                answer.usage.input_tokens +
                                answer.usage.output_tokens
                            ).toLocaleString()}{' '}
                            tokens
                        </span>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
