<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

/**
 * Cuts reader-supplied HTML where its elements would nest deeper than any editor writes, before a
 * parser sees it. An HTML parse costs the document's length times its depth, and the sanitizer
 * walks the tree recursively, so 10,000 nested elements overflow the stack and end the process.
 *
 * The count must never be lower than the depth the parser builds. Every `<` and a letter counts as
 * an element opened, which only overcounts, and an end tag closes one only when it names the
 * innermost counted element and every tag before it was read exactly: quoted attributes, no
 * comment, no raw text element and no foreign content. Past the first tag it cannot read exactly,
 * nothing closes. The parser's implied elements (a table's body and row) at most double the depth.
 */
final class HtmlNesting
{
    /** Chromium's parser flattens below 512 elements too; an editor's deepest list is far above it. */
    public const int MAX_DEPTH = 512;

    private const string TAG = '~<(/?)([a-zA-Z][a-zA-Z0-9-]*)(?:[\t\n\f\r ]+[a-zA-Z_:][a-zA-Z0-9_:.-]*(?:[\t\n\f\r ]*=[\t\n\f\r ]*(?:"[^"]*"|\'[^\']*\'))?)*[\t\n\f\r ]*/?>|<([a-zA-Z/!?]?)~';

    private const array VOID = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];

    private const array INEXACT = ['iframe', 'math', 'noembed', 'noframes', 'noscript', 'plaintext', 'script', 'style', 'svg', 'textarea', 'title', 'xmp'];

    public static function cut(string $html): string
    {
        preg_match_all(self::TAG, $html, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        $open = [];
        $exact = true;

        foreach ($tokens as $token) {
            $name = strtolower($token[2][0] ?? '');
            $closing = $token[1][0] === '/';

            if ($name === '') {
                // A `<` that is no tag read exactly: text when no letter, `/`, `!` or `?` follows.
                if ($token[3][0] === '') {
                    continue;
                }

                $exact = false;

                if (! ctype_alpha($token[3][0])) {
                    continue;
                }
            } elseif ($closing) {
                if ($exact && end($open) === $name) {
                    array_pop($open);
                }

                continue;
            } elseif ($exact && in_array($name, self::VOID, true)) {
                continue;
            }

            if ($exact && in_array($name, self::INEXACT, true)) {
                $exact = false;
            }

            if (count($open) === self::MAX_DEPTH) {
                return substr($html, 0, $token[0][1]);
            }

            $open[] = $name;
        }

        return $html;
    }
}
