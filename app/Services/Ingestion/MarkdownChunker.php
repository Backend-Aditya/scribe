<?php

namespace App\Services\Ingestion;

/**
 * Splits Markdown along its headings, then packs each section's paragraphs into chunks of a bounded size.
 * A chunk never spans two sections, so its heading path always describes all of its content.
 */
class MarkdownChunker
{
    public function __construct(
        private int $maxTokens = 400,
        private int $overlapTokens = 40,
    ) {}

    /**
     * @return list<ChunkDraft>
     */
    public function chunk(string $markdown, string $title): array
    {
        $chunks = [];

        foreach ($this->sections($markdown) as [$path, $body]) {
            $heading = implode(' > ', array_unique([$title, ...$path]));

            foreach ($this->pack($body) as $content) {
                $chunks[] = new ChunkDraft($heading, $content, self::estimateTokens($content));
            }
        }

        return $chunks;
    }

    /**
     * Four characters per token is close enough for sizing; billing uses the provider's own counts.
     */
    public static function estimateTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 4);
    }

    /**
     * @return list<array{0: list<string>, 1: string}>
     */
    private function sections(string $markdown): array
    {
        $sections = [];
        $path = [];
        $body = [];
        $fence = null;

        foreach (explode("\n", $markdown) as $line) {
            if (preg_match('/^\s{0,3}(```+|~~~+)/', $line, $matches)) {
                $fence = match (true) {
                    $fence === null => $matches[1],
                    str_starts_with($matches[1], $fence) => null,
                    default => $fence,
                };
            }

            // A "# comment" inside a code block is not a heading.
            if ($fence === null && preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $line, $matches)) {
                $sections[] = [array_values($path), trim(implode("\n", $body))];
                $level = strlen($matches[1]);
                $path = array_filter($path, fn (int $existing): bool => $existing < $level, ARRAY_FILTER_USE_KEY);
                $path[$level] = $matches[2];
                $body = [];

                continue;
            }

            $body[] = $line;
        }

        $sections[] = [array_values($path), trim(implode("\n", $body))];

        return array_values(array_filter($sections, fn (array $section): bool => $section[1] !== ''));
    }

    /**
     * @return list<string>
     */
    private function pack(string $body): array
    {
        $chunks = [];
        $current = '';

        foreach ($this->pieces($body) as $piece) {
            $candidate = $current === '' ? $piece : $current."\n\n".$piece;

            if ($current !== '' && self::estimateTokens($candidate) > $this->maxTokens) {
                $chunks[] = $current;
                $overlap = $this->overlapFrom($current);
                $candidate = $overlap === '' ? $piece : $overlap."\n\n".$piece;

                if (self::estimateTokens($candidate) > $this->maxTokens) {
                    $candidate = $piece;
                }
            }

            $current = $candidate;
        }

        return $current === '' ? $chunks : [...$chunks, $current];
    }

    /**
     * Paragraphs, with any that exceed the limit broken at sentence ends and, failing that, at a fixed length.
     *
     * @return list<string>
     */
    private function pieces(string $body): array
    {
        $pieces = [];

        foreach (preg_split('/\n\s*\n/', $body) ?: [] as $paragraph) {
            if (self::estimateTokens($paragraph) <= $this->maxTokens) {
                $pieces[] = $paragraph;

                continue;
            }

            $buffer = '';

            foreach (preg_split('/(?<=[.!?])\s+|\n/', $paragraph) ?: [] as $sentence) {
                foreach (mb_str_split($sentence, max(1, $this->maxTokens * 4)) as $part) {
                    $candidate = trim($buffer.' '.$part);

                    if ($buffer !== '' && self::estimateTokens($candidate) > $this->maxTokens) {
                        $pieces[] = $buffer;
                        $candidate = $part;
                    }

                    $buffer = $candidate;
                }
            }

            if ($buffer !== '') {
                $pieces[] = $buffer;
            }
        }

        return array_values(array_filter(array_map(trim(...), $pieces), fn (string $piece): bool => $piece !== ''));
    }

    /**
     * The last sentences of a chunk, repeated in the next one so a fact split across the boundary stays findable.
     */
    private function overlapFrom(string $chunk): string
    {
        $overlap = '';

        foreach (array_reverse(preg_split('/(?<=[.!?])\s+/', $chunk) ?: []) as $sentence) {
            $candidate = trim($sentence.' '.$overlap);

            if (self::estimateTokens($candidate) > $this->overlapTokens) {
                break;
            }

            $overlap = $candidate;
        }

        return $overlap;
    }
}
