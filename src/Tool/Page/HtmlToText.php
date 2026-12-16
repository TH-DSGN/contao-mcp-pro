<?php

declare(strict_types=1);

namespace ThDsgn\ContaoMcpBundle\Tool\Page;

/**
 * Turns a rendered page into readable text: title, meta description and the main
 * content with headings, lists, links and image alt texts. Scripts, styles and
 * other non-content markup are dropped.
 */
final class HtmlToText
{
    private const DROP = ['script', 'style', 'noscript', 'template', 'svg', 'iframe', 'head', 'input', 'select', 'textarea', 'button'];

    /**
     * @return array{title: string, description: string, text: string}
     */
    public function convert(string $html, bool $mainOnly = true): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $title = trim((string) $xpath->evaluate('string(//title)'));
        $description = trim((string) $xpath->evaluate('string(//meta[@name="description"]/@content)'));

        foreach (self::DROP as $tag) {
            foreach (iterator_to_array($document->getElementsByTagName($tag)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $root = null;

        if ($mainOnly) {
            $root = $this->first($xpath, '//main') ?? $this->first($xpath, '//*[@id="main"]');
        }

        $root ??= $this->first($xpath, '//body') ?? $document->documentElement;

        $text = null === $root ? '' : $this->render($root);
        $text = trim((string) preg_replace(["/[ \t]+/u", "/ *\n */u", "/\n{3,}/u"], [' ', "\n", "\n\n"], $text));

        return ['title' => $title, 'description' => $description, 'text' => $text];
    }

    private function first(\DOMXPath $xpath, string $query): \DOMNode|null
    {
        $nodes = $xpath->query($query);

        $node = false === $nodes ? null : $nodes->item(0);

        return $node instanceof \DOMNode ? $node : null;
    }

    private function render(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $node->wholeText;
        }

        if (!$node instanceof \DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if ('img' === $tag) {
            $alt = trim($node->getAttribute('alt'));

            return '' !== $alt ? ' [Image: '.$alt.'] ' : ' [Image] ';
        }

        if ('br' === $tag) {
            return "\n";
        }

        $inner = '';

        foreach ($node->childNodes as $child) {
            $inner .= $this->render($child);
        }

        $inline = trim((string) preg_replace('/\s+/u', ' ', $inner));

        return match (true) {
            1 === preg_match('/^h([1-6])$/', $tag, $m) => "\n\n".str_repeat('#', (int) $m[1]).' '.$inline."\n\n",
            'li' === $tag => "\n- ".$inline,
            'a' === $tag && '' !== $inline => $this->link($inline, $node->getAttribute('href')),
            \in_array($tag, ['p', 'div', 'section', 'article', 'header', 'footer', 'nav', 'aside', 'ul', 'ol', 'table', 'tr', 'figure', 'blockquote'], true) => "\n".$inner."\n",
            \in_array($tag, ['td', 'th'], true) => $inline.' | ',
            default => $inner,
        };
    }

    private function link(string $text, string $href): string
    {
        $href = trim($href);

        if ('' === $href || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
            return $text;
        }

        return '['.$text.']('.$href.')';
    }
}
