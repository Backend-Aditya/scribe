import { cn } from '@/lib/utils';

const markers = ['bg-marker-1', 'bg-marker-2', 'bg-marker-3'];

/**
 * The colour of a citation, the same in the answer and in its source.
 */
export function markerColor(marker: number): string {
    return markers[(marker - 1) % markers.length];
}

export function MarkerNumber({
    marker,
    className,
}: {
    marker: number;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex min-w-5 items-center justify-center rounded-sm px-1 text-xs leading-5 font-semibold text-ink tabular-nums',
                markerColor(marker),
                className,
            )}
        >
            {marker}
        </span>
    );
}

/**
 * An answer with its [1] style citations shown as coloured numbers.
 */
export function AnswerText({ text }: { text: string }) {
    return text.split(/(\[\d+\])/).map((part, index) => {
        const marker = part.match(/^\[(\d+)\]$/)?.[1];

        return marker ? (
            <MarkerNumber key={index} marker={Number(marker)} />
        ) : (
            part
        );
    });
}
