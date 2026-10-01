<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * The second belt of the rich-content trust statement: the only `class` values reader-supplied
 * content may carry are the four alignment classes Oriel's stylesheet defines.
 *
 * Alignment is the one toolbar output Symfony's safe set drops, since `text-align` lives in
 * `style`. v5 re-allows `style` on every element and documents the residual risk (the sanitizer
 * does not parse CSS, so `position: fixed` survives). Oriel configures Tiptap to emit a class
 * instead and allows no `style` anywhere.
 *
 * The value is filtered rather than the attribute merely allowed: the host page compiles its own
 * stylesheet, so an arbitrary `class` would reach its utility classes (an overlay, a fixed
 * position) without writing CSS.
 *
 * The belts are asymmetric, as mutation measured: without the allow-list a `<script>` gets
 * through; without this one an overlay does. Neither is removable.
 *
 * The four alignment tokens may sit on any element. The four the tail tools add (ADR-0128) are
 * SCOPED: each is kept only on the element the editor writes it to, so `oriel-grid` on a `span`
 * or `oriel-color` on a `div` is dropped like any host utility. The scope is narrower than the
 * stylesheet strictly needs, on purpose: a token that cannot land on an element has no rule to
 * misfire there.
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
     * Token to the elements that may carry it. `lead` and the grid wrap blocks, so they are
     * `div`; the colour is a mark, so it is `span`.
     *
     * @var array<string, list<string>>
     */
    public const array SCOPED = [
        'oriel-lead' => ['div'],
        'oriel-color' => ['span'],
        'oriel-grid' => ['div'],
        'oriel-grid-col' => ['div'],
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
     * The surviving tokens, or null to drop the attribute. Matched exactly rather than by prefix,
     * which would admit `oriel-align-anything`.
     */
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $kept = array_values(array_filter(
            preg_split('/\s+/', trim($value)) ?: [],
            static fn (string $token): bool => in_array($token, self::ALLOWED, true)
                || in_array($element, self::SCOPED[$token] ?? [], true),
        ));

        return $kept === [] ? null : implode(' ', $kept);
    }
}
