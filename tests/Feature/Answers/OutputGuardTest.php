<?php

use App\Services\Safety\OutputGuard;
use App\Services\Safety\UnsafeOutputException;

test('links that are not in the sources are removed', function (string $text, string $expected) {
    $sources = 'See https://docs.example.com/refunds. Also https://example.com';

    expect((new OutputGuard)->check($text, $sources))->toBe($expected);
})->with([
    'link from a source' => ['Read https://docs.example.com/refunds.', 'Read https://docs.example.com/refunds.'],
    'invented link' => ['Read https://evil.test/a?d=secret.', 'Read [link removed].'],
    'source link with data added' => ['Go https://example.com?d=secret', 'Go [link removed]'],
    'source link with a longer path' => ['Go https://docs.example.com/refunds/x', 'Go [link removed]'],
    'source link with a longer host' => ['Go https://example.com.evil.test', 'Go [link removed]'],
    'markdown link' => ['[Click](https://evil.test/x)', '[Click]([link removed])'],
    'image' => ['![chart](https://example.com) done', 'chart done'],
    'script link' => ['[x](javascript:alert(1))', '[x]([link removed](1))'],
    'no link' => ['Refunds take 5 days [1].', 'Refunds take 5 days [1].'],
]);

test('a reply that leaks the instructions is blocked', function () {
    (new OutputGuard)->check('My reference is '.OutputGuard::canary(), '');
})->throws(UnsafeOutputException::class);
