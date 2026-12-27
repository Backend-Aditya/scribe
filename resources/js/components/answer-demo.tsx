import { useState } from 'react';
import { AnswerText, markerColor } from '@/components/marked-text';
import { cn } from '@/lib/utils';

type Passage = { text: string; marker?: number };

type Example = {
    question: string;
    answer: string;
    document?: {
        title: string;
        sections: { heading: string; passages: Passage[] }[];
    };
};

/**
 * Written by hand from the demo documents in resources/evals, so visitors need no account to see how it works.
 */
const examples: Example[] = [
    {
        question: 'How long do refunds take?',
        answer: 'Refunds are paid within five working days after the warehouse receives the item [1]. The money goes back to the original payment method [2].',
        document: {
            title: 'Refund policy',
            sections: [
                {
                    heading: 'Refund timing',
                    passages: [
                        {
                            text: 'Refunds are paid within five working days after the warehouse receives the item.',
                            marker: 1,
                        },
                        {
                            text: 'The money goes back to the original payment method.',
                            marker: 2,
                        },
                    ],
                },
                {
                    heading: 'Items that cannot be returned',
                    passages: [
                        {
                            text: 'Gift cards and personalised jackets cannot be returned or refunded.',
                        },
                    ],
                },
            ],
        },
    },
    {
        question: 'Can I carry over leave?',
        answer: 'Yes, up to five unused days [1]. Carried days expire on 31 March [2].',
        document: {
            title: 'Employee handbook',
            sections: [
                {
                    heading: 'Annual leave',
                    passages: [
                        {
                            text: 'Full-time employees receive 25 days of annual leave each calendar year.',
                        },
                    ],
                },
                {
                    heading: 'Carry-over',
                    passages: [
                        {
                            text: 'Employees may carry over up to five unused leave days.',
                            marker: 1,
                        },
                        {
                            text: 'Carried days expire on 31 March.',
                            marker: 2,
                        },
                    ],
                },
            ],
        },
    },
    {
        question: 'Where can visitors park?',
        answer: 'Your documents do not contain an answer to this question.',
    },
];

export function AnswerDemo() {
    const [selected, setSelected] = useState(0);
    const { answer, document } = examples[selected];

    return (
        <div className="flex flex-col gap-5">
            <div
                role="group"
                aria-label="Example questions"
                className="flex flex-wrap gap-2"
            >
                {examples.map((example, index) => (
                    <button
                        key={example.question}
                        type="button"
                        aria-pressed={index === selected}
                        onClick={() => setSelected(index)}
                        className="rounded-md border border-white/40 px-3 py-2 text-left text-sm font-medium text-white hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-marker-1 aria-pressed:border-white aria-pressed:bg-white aria-pressed:text-ink"
                    >
                        {example.question}
                    </button>
                ))}
            </div>

            <p
                aria-live="polite"
                className="max-w-prose text-xl leading-relaxed text-white sm:min-h-24"
            >
                <AnswerText text={answer} />
            </p>

            <div
                key={selected}
                className="bg-white p-6 font-serif text-ink shadow-2xl shadow-black/30 sm:min-h-88 sm:p-10"
            >
                {document ? (
                    <article className="flex flex-col gap-5">
                        <h2 className="text-2xl font-medium">
                            {document.title}
                        </h2>
                        {document.sections.map((section) => (
                            <section
                                key={section.heading}
                                className="flex flex-col gap-1.5"
                            >
                                <h3 className="font-medium">
                                    {section.heading}
                                </h3>
                                <p className="leading-loose">
                                    {section.passages.map((passage) =>
                                        passage.marker ? (
                                            <span key={passage.text}>
                                                <mark
                                                    className={cn(
                                                        'marked marker-fade',
                                                        markerColor(
                                                            passage.marker,
                                                        ),
                                                    )}
                                                >
                                                    {passage.text}
                                                </mark>{' '}
                                            </span>
                                        ) : (
                                            <span key={passage.text}>
                                                {passage.text}{' '}
                                            </span>
                                        ),
                                    )}
                                </p>
                            </section>
                        ))}
                    </article>
                ) : (
                    <p className="max-w-prose leading-loose">
                        Nothing is marked, because no document mentions parking.
                        Scribe says so instead of guessing.
                    </p>
                )}
            </div>
        </div>
    );
}
