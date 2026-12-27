<?php

use App\Services\Ingestion\HtmlToMarkdown;
use App\Services\Ingestion\TextExtractor;
use App\Services\Ingestion\UnreadableDocumentException;

test('html keeps its structure and drops page furniture', function () {
    $html = <<<'HTML'
        <html><body><header><a href="/">Logo</a></header><nav>Menu</nav>
        <article><header><h1>Refunds</h1></header><p>Paid in <b>five</b> days.</p>
        <ul><li>Cards</li><li>Cash</li></ul><pre># not a heading</pre>
        <table><tr><th>Plan</th><th>Fee</th></tr></table></article>
        <script>alert(1)</script><footer>Copyright</footer></body></html>
        HTML;

    $markdown = (new TextExtractor(new HtmlToMarkdown))->extract($html, 'text/html');

    expect($markdown)
        ->toContain('# Refunds', 'Paid in five days.', "- Cards\n- Cash", "```\n# not a heading\n```", '| Plan | Fee |')
        ->not->toContain('Logo', 'Menu', 'alert', 'Copyright');
});

test('text from a pdf is extracted', function () {
    $stream = 'BT /F1 12 Tf 72 720 Td (Invoices are due in 30 days) Tj ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];

    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    $start = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n".implode('', array_map(fn (int $offset): string => sprintf("%010d 00000 n \n", $offset), $offsets));
    $pdf .= "trailer << /Size 6 /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF";

    expect((new TextExtractor(new HtmlToMarkdown))->extract($pdf, 'application/pdf'))->toContain('Invoices are due in 30 days');
});

test('bytes that postgres rejects are removed', function () {
    expect((new TextExtractor(new HtmlToMarkdown))->extract("Caf\xE9 \0open\r\nnow", 'text/plain'))->toBe("Caf? open\nnow");
});

test('unreadable files are rejected', function (string $contents, string $mimeType) {
    (new TextExtractor(new HtmlToMarkdown))->extract($contents, $mimeType);
})->with([
    'broken pdf' => ['not a pdf', 'application/pdf'],
    'empty text' => ["  \n ", 'text/plain'],
    'unsupported type' => ['x', 'image/png'],
])->throws(UnreadableDocumentException::class);
