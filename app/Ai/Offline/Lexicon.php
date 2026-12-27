<?php

namespace App\Ai\Offline;

use Illuminate\Support\Str;

/**
 * Word matching for the offline models: lower-cased content words with common English endings removed.
 */
class Lexicon
{
    private const array STOP_WORDS = [
        'a', 'about', 'after', 'all', 'an', 'and', 'any', 'are', 'as', 'at', 'be', 'before', 'but', 'by', 'can', 'could', 'do', 'does', 'for', 'from', 'get', 'had', 'has', 'have', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'long', 'many', 'may', 'me', 'much', 'must', 'my', 'no', 'not', 'of', 'on', 'one', 'or', 'our', 'should', 'so', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'they', 'this', 'to', 'up', 'us', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'you', 'your',
    ];

    /**
     * @return list<string>
     */
    public static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', Str::lower($text), $matches);

        return array_values(array_map(self::stem(...), array_diff($matches[0], self::STOP_WORDS)));
    }

    /**
     * Share of the query's words that appear in the text, from 0 to 1.
     */
    public static function coverage(string $query, string $text): float
    {
        $words = array_unique(self::words($query));

        return $words === [] ? 0.0 : count(array_intersect($words, self::words($text))) / count($words);
    }

    /**
     * @return list<string>
     */
    public static function sentences(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+|\n+/', $text) ?: [];

        return array_values(array_filter(
            array_map(fn (string $sentence): string => trim($sentence, " \t-*|"), $sentences),
            fn (string $sentence): bool => $sentence !== '' && ! str_starts_with($sentence, '#'),
        ));
    }

    private static function stem(string $word): string
    {
        return mb_strlen($word) < 5 ? rtrim($word, 's') : (string) preg_replace('/(?:ing|ed|es|s|e)$/', '', $word);
    }
}
