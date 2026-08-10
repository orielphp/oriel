<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * BELT TWO of the rich-content trust statement (ADR-0057 D5): the only `class`
 * values reader-supplied content may carry are the four alignment classes Oriel's
 * own stylesheet defines.
 *
 * WHY A `class` ATTRIBUTE EXISTS HERE AT ALL. Alignment is the one tool in the
 * elected toolbar whose output Symfony's safe set drops: `text-align` lives in a
 * `style` attribute, and `'style' => false` in the W3C reference. Filament v5
 * solves this by re-allowing `style` on every element
 * (`SupportServiceProvider.php:122`, verified at v5.7.6) and documents the result
 * as accepted residual risk, because the sanitizer does not parse CSS — so
 * `position: fixed` and `background: url(...)` survive in v5's output. Oriel does
 * not take that trade: the adapter configures Tiptap to emit a CLASS instead, and
 * no `style` attribute is allowed anywhere.
 *
 * WHY THE VALUE IS FILTERED RATHER THAN THE ATTRIBUTE MERELY ALLOWED. Allowing
 * `class` globally would reopen a weaker version of the same hole from the other
 * side. The host page compiles its own stylesheet, so a reader who can write an
 * arbitrary `class` can reach whatever utility classes that stylesheet already
 * contains — an overlay, a fixed position, a hidden element — without ever
 * writing CSS. Symfony's own `withAttributeSanitizer()` seam filters the VALUE,
 * so the attribute survives with exactly the tokens Oriel emits and nothing else.
 *
 * THE TWO BELTS ARE ASYMMETRIC and ADR-0057's mutation check measured it rather
 * than asserting it: removing the allow-list belt lets a `<script>` through, which
 * is execution; removing this one lets an overlay through, which is not. Neither
 * subsumes the other, and neither is removable.
 */
final readonly class AlignmentClassSanitizer implements AttributeSanitizerInterface
{
    /**
     * The four classes the renderer's stylesheet defines for alignment. A prefixed
     * namespace rather than a bare utility name, so a token that survives this
     * filter still cannot collide with a host's own class.
     *
     * @var list<string>
     */
    public const array ALLOWED = [
        'oriel-align-start',
        'oriel-align-center',
        'oriel-align-end',
        'oriel-align-justify',
    ];

    /**
     * Every element: alignment applies to paragraphs and headings alike, and
     * scoping by element would only add a second list to keep in step.
     *
     * @return list<string>|null
     */
    public function getSupportedElements(): ?array
    {
        return null;
    }

    /**
     * Narrowed from the interface's `?array`: this sanitizer is only ever about
     * `class`, and "all attributes" would hand it every value on the page.
     *
     * @return list<string>
     */
    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    /**
     * The surviving tokens, or null to drop the attribute entirely.
     *
     * Tokens are matched exactly against the allow-list rather than by prefix: a
     * prefix check on `oriel-align-` would admit `oriel-align-anything`, and the
     * point of the list is that it names what the stylesheet actually defines.
     */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $kept = array_values(array_filter(
            preg_split('/\s+/', trim($value)) ?: [],
            static fn (string $token): bool => in_array($token, self::ALLOWED, true),
        ));

        return $kept === [] ? null : implode(' ', $kept);
    }
}
