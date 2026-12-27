<?php

namespace App\Services\Ingestion;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Keeps the structure chunking relies on (headings, lists, code, table rows) and drops page furniture.
 */
class HtmlToMarkdown
{
    private const array IGNORED = ['script', 'style', 'noscript', 'template', 'nav', 'footer', 'aside', 'form', 'svg', 'iframe', 'button'];

    private const array BLOCKS = ['p', 'div', 'section', 'article', 'main', 'header', 'blockquote', 'ul', 'ol', 'table', 'figure', 'dl', 'dt', 'dd'];

    public function convert(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $root = $document->querySelector('main') ?? $document->querySelector('article') ?? $document->body;

        return $root === null ? '' : $this->children($root);
    }

    private function children(Node $node): string
    {
        $markdown = '';

        foreach ($node->childNodes as $child) {
            $markdown .= match (true) {
                $child instanceof Text => preg_replace('/\s+/u', ' ', $child->data),
                $child instanceof Element => $this->element($child),
                default => '',
            };
        }

        return $markdown;
    }

    private function element(Element $element): string
    {
        $tag = strtolower($element->localName);

        return match (true) {
            in_array($tag, self::IGNORED, true) => '',
            // An article's header holds its title; a site header holds logos and menus.
            $tag === 'header' && $element->querySelector('h1') === null => '',
            preg_match('/^h([1-6])$/', $tag, $level) === 1 => "\n\n".str_repeat('#', (int) $level[1]).' '.trim($this->children($element))."\n\n",
            $tag === 'pre' => "\n\n```\n".trim((string) $element->textContent, "\n")."\n```\n\n",
            $tag === 'li' => "\n- ".trim($this->children($element)),
            $tag === 'tr' => "\n".$this->tableRow($element),
            $tag === 'br' => "\n",
            in_array($tag, self::BLOCKS, true) => "\n\n".trim($this->children($element))."\n\n",
            default => $this->children($element),
        };
    }

    private function tableRow(Element $row): string
    {
        $cells = [];

        foreach ($row->children as $cell) {
            $cells[] = trim($this->children($cell));
        }

        return '| '.implode(' | ', $cells).' |';
    }
}
