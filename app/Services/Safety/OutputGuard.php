<?php

namespace App\Services\Safety;

/**
 * Last check on model output. It assumes a source may have carried instructions the model followed, so it blocks
 * the two ways that does damage in a text reply: leaking the instructions, and links that carry data out.
 */
class OutputGuard
{
    /**
     * A marker placed in every agent's instructions. It never belongs in a reply.
     */
    public static function canary(): string
    {
        return 'sc-'.substr(hash_hmac('sha256', 'output-guard', config()->string('app.key')), 0, 16);
    }

    /**
     * @param  string  $sources  The text the model was given. URLs that appear in it may be repeated.
     */
    public function check(string $text, string $sources): string
    {
        if (str_contains($text, self::canary())) {
            throw new UnsafeOutputException('A model reply contained its own instructions.');
        }

        // Images load without a click, so none are allowed, whatever their address.
        $text = (string) preg_replace('/!\[([^\]]*)\]\([^)]*\)/', '$1', $text);

        return (string) preg_replace_callback(
            '~\b(?:[a-z][a-z0-9+.\-]*://|www\.|(?:javascript|data):)[^\s<>()\[\]"\']+~i',
            function (array $match) use ($sources): string {
                $url = rtrim($match[0], '.,;:!?*_`');

                return $this->appearsIn($url, $sources) ? $match[0] : '[link removed]'.substr($match[0], strlen($url));
            },
            $text,
        );
    }

    /**
     * The whole URL must match: a source's URL with a query string added is exactly what exfiltration looks like.
     */
    private function appearsIn(string $url, string $sources): bool
    {
        return preg_match('~'.preg_quote($url, '~').'(?=$|[\s<>()\[\]"\'.,;:!?*_`])(?![.,;:!?][^\s<>()\[\]"\'])~i', $sources) === 1;
    }
}
