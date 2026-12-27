<?php

use App\Services\Ingestion\MarkdownChunker;

test('each chunk carries the heading path of its section', function () {
    $markdown = "Intro.\n\n# Leave\n\nAsk early.\n\n## Carry-over\n\nFive days.\n\n# Pay\n\nMonthly.";

    $chunks = (new MarkdownChunker)->chunk($markdown, 'Handbook');

    expect(array_map(fn ($chunk) => [$chunk->heading, $chunk->content], $chunks))->toBe([
        ['Handbook', 'Intro.'],
        ['Handbook > Leave', 'Ask early.'],
        ['Handbook > Leave > Carry-over', 'Five days.'],
        ['Handbook > Pay', 'Monthly.'],
    ]);
});

test('a comment inside a code block is not a heading', function () {
    $chunks = (new MarkdownChunker)->chunk("# Setup\n\n```\n# install\nmake\n```", 'Guide');

    expect($chunks)->toHaveCount(1)
        ->and($chunks[0]->heading)->toBe('Guide > Setup')
        ->and($chunks[0]->content)->toContain('# install');
});

test('long sections are split within the limit and overlap by whole sentences', function () {
    $paragraphs = array_map(fn (int $i): string => "Paragraph number {$i} says something. It ends with fact {$i}.", range(1, 20));

    $chunks = (new MarkdownChunker(maxTokens: 50, overlapTokens: 10))->chunk(implode("\n\n", $paragraphs), 'Doc');

    expect(count($chunks))->toBeGreaterThan(3);

    foreach ($chunks as $index => $chunk) {
        expect($chunk->tokenCount)->toBeLessThanOrEqual(50);

        if ($index > 0) {
            preg_match_all('/It ends with fact \d+\./', $chunks[$index - 1]->content, $facts);
            expect($chunk->content)->toStartWith(end($facts[0]));
        }
    }
});

test('no text is lost when a single paragraph exceeds the limit', function (string $text) {
    $chunks = (new MarkdownChunker(maxTokens: 20, overlapTokens: 0))->chunk($text, 'Doc');

    $joined = implode('', array_map(fn ($chunk) => $chunk->content, $chunks));

    expect(preg_replace('/\s/', '', $joined))->toBe(preg_replace('/\s/', '', $text))
        ->and(max(array_map(fn ($chunk) => $chunk->tokenCount, $chunks)))->toBeLessThanOrEqual(20);
})->with([
    'sentences' => [str_repeat('A short sentence here. ', 30)],
    'no spaces at all' => [str_repeat('abcdefghij', 60)],
]);

test('a document with headings only produces no chunks', function () {
    expect((new MarkdownChunker)->chunk("# One\n\n## Two", 'Doc'))->toBe([]);
});
