<?php

use App\Services\Safety\PersonalDataRedactor;

test('personal data is replaced', function (string $text, string $expected) {
    expect((new PersonalDataRedactor)->redact($text))->toBe($expected);
})->with([
    'email' => ['Write to jane.doe+hr@example.co.uk.', 'Write to [EMAIL].'],
    'international phone' => ['Call +44 20 7946 0958 now', 'Call [PHONE] now'],
    'us phone' => ['Call (555) 010-4477 now', 'Call [PHONE] now'],
    'card with spaces' => ['Card 4111 1111 1111 1111.', 'Card [CARD].'],
    'iban' => ['Pay GB82 WEST 1234 5698 7654 32 today', 'Pay [IBAN] today'],
    'social security number' => ['SSN 536-90-4399', 'SSN [SSN]'],
]);

test('ordinary numbers are kept', function (string $text) {
    expect((new PersonalDataRedactor)->redact($text))->toBe($text);
})->with([
    'date' => ['Due 2026-12-27 at 10:30'],
    'long number that fails the card checksum' => ['Order 1234567890123456'],
    'ulid' => ['Document 01JGF3Y5Z7QW8R9T0V1X2Y3Z4A'],
    'uuid' => ['Client 018f3c1e-7b2a-7c55-9a10-123456789012'],
    'money' => ['Revenue was 1,250,000.50 in 2025'],
    'version' => ['PHP 8.5.1 and Postgres 17.2'],
]);

test('nested strings are redacted', function () {
    expect((new PersonalDataRedactor)->redactArray(['a' => ['b' => 'x@example.com'], 'n' => 5]))
        ->toBe(['a' => ['b' => '[EMAIL]'], 'n' => 5]);
});
