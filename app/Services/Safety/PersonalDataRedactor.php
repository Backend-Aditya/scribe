<?php

namespace App\Services\Safety;

/**
 * Replaces personal data with a placeholder before text reaches a model. It covers structured identifiers
 * (email, phone, payment card, IBAN, US social security number). Names and addresses are not detected.
 */
class PersonalDataRedactor
{
    public function redact(string $text): string
    {
        $text = (string) preg_replace('/[\p{L}\p{N}._%+\-]+@[\p{L}\p{N}.\-]+\.\p{L}{2,}/u', '[EMAIL]', $text);
        $text = $this->replaceIf('/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){2,7}(?: ?[A-Z0-9]{1,3})?\b/', '[IBAN]', $text, $this->isIban(...));
        $text = $this->replaceIf('/(?<![\w-])\d(?:[ -]?\d){12,18}(?![\w-])/', '[CARD]', $text, $this->isCardNumber(...));
        $text = (string) preg_replace('/(?<![\w-])(?!000|666|9)\d{3}-(?!00)\d{2}-(?!0000)\d{4}(?![\w-])/', '[SSN]', $text);
        $text = (string) preg_replace('/(?<![\w.])\+\d(?:[ .\-()]{0,2}\d){7,14}(?!\w)/', '[PHONE]', $text);

        return (string) preg_replace('/(?<![\w.\-])(?:\(\d{3}\) ?|\d{3}[ .\-])\d{3}[ .\-]\d{4}(?![\w\-])/', '[PHONE]', $text);
    }

    /**
     * Redact every string in a nested structure, leaving keys and other types alone.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactArray(array $data): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_string($value) => $this->redact($value),
            is_array($value) => $this->redactArray($value),
            default => $value,
        }, $data);
    }

    /**
     * @param  callable(string): bool  $matches
     */
    private function replaceIf(string $pattern, string $placeholder, string $text, callable $matches): string
    {
        return (string) preg_replace_callback(
            $pattern,
            fn (array $match): string => $matches((string) preg_replace('/[ -]/', '', $match[0])) ? $placeholder : $match[0],
            $text,
        );
    }

    /**
     * Luhn checksum, which rules out most order numbers and other long digit runs.
     */
    private function isCardNumber(string $digits): bool
    {
        $sum = 0;

        foreach (array_reverse(str_split($digits)) as $index => $digit) {
            $value = (int) $digit * ($index % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }

    private function isIban(string $iban): bool
    {
        $numeric = (string) preg_replace_callback(
            '/[A-Z]/',
            fn (array $letter): string => (string) (ord($letter[0]) - 55),
            substr($iban, 4).substr($iban, 0, 4),
        );

        return array_reduce(str_split($numeric), fn (int $carry, string $digit): int => ($carry * 10 + (int) $digit) % 97, 0) === 1;
    }
}
