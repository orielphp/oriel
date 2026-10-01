<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Plain text from markup that has already crossed the belts, for a mail's text part, a
 * notification or a search index: what v5's `RichContentRenderer::toText()` is for.
 *
 * Blocks are separated by a blank line. A list is one block with an item per line, a table is one
 * block with a row per line and a tab between cells, and a hard break is a newline. Whitespace
 * inside a block collapses as a browser collapses it, except inside `pre`.
 *
 * It reads sanitized output and never raw content, so nothing here parses what a reader typed:
 * `RichContentRenderer::toText()` is the only caller, and it renders first.
 */
final class PlainTextExtractor
{
    private const array BLOCKS = [
        'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'blockquote', 'pre', 'details', 'summary', 'ul', 'ol',
        'table', 'figure', 'section', 'article', 'header', 'footer', 'hr',
    ];

    public static function extract(string $sanitizedHtml): string
    {
        $document = HTMLDocument::createFromString('<!DOCTYPE html><body></body>', LIBXML_NOERROR);
        $body = $document->body;

        if ($body === null) {
            return '';
        }

        $body->innerHTML = $sanitizedHtml;

        return implode("\n\n", self::blocks($body));
    }

    /**
     * The blocks inside a container: loose inline content between block children is a block of
     * its own, so `a<p>b</p>c` reads as three.
     *
     * @return list<string>
     */
    private static function blocks(Node $container): array
    {
        $blocks = [];
        $inline = '';

        $flush = static function () use (&$blocks, &$inline): void {
            $text = self::tidy($inline);
            $inline = '';

            if ($text !== '') {
                $blocks[] = $text;
            }
        };

        foreach ($container->childNodes as $child) {
            if ($child instanceof Text) {
                $inline .= $child->data;

                continue;
            }

            if (! $child instanceof Element) {
                continue;
            }

            $tag = strtolower($child->localName);

            if ($tag === 'br') {
                $inline .= "\n";

                continue;
            }

            if (! in_array($tag, [...self::BLOCKS, 'li', 'table'], true)) {
                $inline .= self::inline($child);

                continue;
            }

            $flush();

            $block = match ($tag) {
                'ul', 'ol' => self::list($child),
                'table' => self::table($child),
                'pre' => $child->textContent,
                default => null,
            };

            if ($block !== null) {
                $text = $tag === 'pre' ? rtrim($block, "\n") : $block;

                if ($text !== '') {
                    $blocks[] = $text;
                }

                continue;
            }

            array_push($blocks, ...self::blocks($child));
        }

        $flush();

        return $blocks;
    }

    /** An inline element's text, breaks included. */
    private static function inline(Element $element): string
    {
        $text = '';

        foreach ($element->childNodes as $child) {
            if ($child instanceof Text) {
                $text .= $child->data;
            } elseif ($child instanceof Element) {
                $text .= strtolower($child->localName) === 'br' ? "\n" : self::inline($child);
            }
        }

        return $text;
    }

    private static function list(Element $list): string
    {
        $items = [];

        foreach ($list->childNodes as $item) {
            if ($item instanceof Element) {
                $items[] = implode("\n", self::blocks($item));
            }
        }

        return implode("\n", array_filter($items, static fn (string $item): bool => $item !== ''));
    }

    /**
     * The table's own rows. A nested table's rows belong to the nested table, which the cell's
     * recursion reaches once: a descendant query here would collect them again, and read a table
     * nested n deep 2^n times.
     */
    private static function table(Element $table): string
    {
        $rows = [];

        foreach (self::ownRows($table) as $row) {
            $cells = [];

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof Element) {
                    $cells[] = str_replace("\n", ' ', implode(' ', self::blocks($cell)));
                }
            }

            $rows[] = implode("\t", $cells);
        }

        return implode("\n", $rows);
    }

    /** @return list<Element> */
    private static function ownRows(Element $table): array
    {
        $rows = [];

        foreach ($table->childNodes as $child) {
            if (! $child instanceof Element) {
                continue;
            }

            $tag = strtolower($child->localName);

            if ($tag === 'tr') {
                $rows[] = $child;
            } elseif (in_array($tag, ['thead', 'tbody', 'tfoot'], true)) {
                array_push($rows, ...self::ownRows($child));
            }
        }

        return $rows;
    }

    /** Browser whitespace: runs collapse to one space, a break stays a newline, edges go. */
    private static function tidy(string $text): string
    {
        $lines = array_map(
            static fn (string $line): string => trim((string) preg_replace('/[ \t\r\f]+/', ' ', $line)),
            explode("\n", $text),
        );

        return trim(implode("\n", $lines));
    }
}
