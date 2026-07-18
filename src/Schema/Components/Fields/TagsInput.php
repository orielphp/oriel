<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A free-text tags field (ADR-0027 D7). The wire value is always an array of
 * strings, the canonical shape; Filament's separator() string storage is
 * deferred. A tag is added on Enter or a comma, and suggestions() offers
 * autocomplete candidates. The per-tag remove aria rides the translations bag
 * so the renderer interpolates the tag label.
 */
final class TagsInput extends Field
{
    use HasPlaceholder;

    /**
     * The initial tags, an array of strings. An empty list is the natural
     * initial value, so an empty array is omitted per ADR-0002 canonical form
     * (the renderer seeds the empty array).
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    /**
     * Autocomplete candidate tags (Filament's suggestions()), a list of
     * strings. Omitted when empty per ADR-0002 canonical form.
     *
     * @param  array<array-key, mixed>|Closure  $suggestions
     */
    public function suggestions(array|Closure $suggestions): static
    {
        return $this->propUnlessResolved('suggestions', $suggestions, []);
    }

    protected function type(): string
    {
        return 'tags-input';
    }

    /**
     * The per-tag remove control has no author setter, so its aria rides the
     * translations bag (ADR-0014 D3), interpolated in the renderer with the tag
     * label.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $props['translations'] = ['remove' => $this->chrome('forms.tag_remove')];

        return $props;
    }
}
