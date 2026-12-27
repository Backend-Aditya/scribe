<?php

namespace App\Services\Ingestion;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Turns an uploaded or fetched file into Markdown.
 */
class TextExtractor
{
    public const array MIME_TYPES = ['application/pdf', 'text/html', 'application/xhtml+xml', 'text/markdown', 'text/x-markdown', 'text/plain'];

    public function __construct(private HtmlToMarkdown $html) {}

    public function extract(string $contents, string $mimeType): string
    {
        $text = match ($mimeType) {
            'application/pdf' => $this->fromPdf($contents),
            'text/html', 'application/xhtml+xml' => $this->html->convert($contents),
            'text/markdown', 'text/x-markdown', 'text/plain' => $contents,
            default => throw new UnreadableDocumentException("Files of type [{$mimeType}] are not supported."),
        };

        $text = $this->normalise($text);

        if ($text === '') {
            throw new UnreadableDocumentException('No text could be extracted. Scanned PDFs need OCR before upload.');
        }

        return $text;
    }

    private function fromPdf(string $contents): string
    {
        try {
            return (new Parser)->parseContent($contents)->getText();
        } catch (Throwable $exception) {
            throw new UnreadableDocumentException('The PDF could not be read: '.$exception->getMessage(), previous: $exception);
        }
    }

    private function normalise(string $text): string
    {
        // Postgres rejects invalid UTF-8 and NUL bytes, and both are common in PDFs.
        $text = str_replace("\0", '', mb_scrub($text, 'UTF-8'));
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/[ \t]+$/m', '', $text);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $text));
    }
}
