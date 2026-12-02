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
 * `style`. Oriel configures Tiptap to emit a class instead and allows `style` on a `span` alone, narrowed
 * to a colour by ContentAttributeSanitizer (the sanitizer does not parse CSS, so `position: fixed`
 * would survive anywhere wider).
 *
 * The value is filtered rather than the attribute merely allowed: the host page compiles its own
 * stylesheet, so an arbitrary `class` would reach its utility classes (an overlay, a fixed
 * position) without writing CSS.
 *
 * The belts are asymmetric, as mutation measured: without the allow-list a `<script>` gets
 * through; without this one an overlay does. Neither is removable.
 *
 * The four alignment tokens may sit on any element. The four the tail tools add are SCOPED: each
 * is kept only on the element the editor writes it to, so `oriel-grid` on a `span` or
 * `oriel-color` on a `div` is dropped like any host utility. The scope is narrower than the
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
     * The classes v5's editor writes, read as the Oriel token that does the same job. A v5
     * document keeps its stored markup; only the rendered output carries the Oriel token, so the
     * alias lives and dies on the read side. Each alias inherits the scope of its token, and the
     * mapped token is what survives, so a v5 name never reaches the page itself.
     *
     * @var array<string, string>
     */
    public const array ALIASES = [
        'lead' => 'oriel-lead',
        'color' => 'oriel-color',
        'grid-layout' => 'oriel-grid',
        'grid-layout-col' => 'oriel-grid-col',
    ];

    /**
     * Every element: alignment applies to paragraphs and headings alike, and
     * scoping by element would only add a second list to keep in step.
     *
     * @return list<string>|null
     */
    #[\Override]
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
    #[\Override]
    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    /**
     * The surviving tokens, or null to drop the attribute. Matched exactly rather than by prefix,
     * which would admit `oriel-align-anything`.
     */
    #[\Override]
    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $tokens = array_map(
            static fn (string $token): string => self::ALIASES[$token] ?? $token,
            preg_split('/\s+/', trim($value)) ?: [],
        );

        $kept = array_values(array_unique(array_filter(
            $tokens,
            static fn (string $token): bool => in_array($token, self::ALLOWED, true)
                || in_array($element, self::SCOPED[$token] ?? [], true),
        )));

        return $kept === [] ? null : implode(' ', $kept);
    }
}
