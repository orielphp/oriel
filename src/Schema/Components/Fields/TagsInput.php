<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * A free-text tags field (ADR-0027 D7, listbox amendment 2026-07-19). The wire
 * value is always an array of strings, the canonical shape; Filament's
 * separator() string storage is deferred. A tag is added on Enter or a comma,
 * and suggestions() offers autocomplete candidates surfaced as a filtered
 * listbox anchored to the input (combobox pattern). The per-tag remove aria
 * rides the translations bag so the renderer interpolates the tag label; when
 * suggestions exist the listbox chrome (its accessible name and empty-results
 * copy) rides the same bag.
 */
final class TagsInput extends Field
{
    use HasAffixes;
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
     * ADR-0029 fill: only a list fits the array-of-strings wire shape; an
     * associative array or scalar is ignored.
     */
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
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

    /**
     * Whether the suggestions listbox shows every not-yet-chosen candidate
     * while the input is empty (the default, a browse-all combobox) or stays
     * closed until the user types. An Oriel extension with no Filament
     * equivalent. Mirrors native(): omitted at its true default per ADR-0002
     * canonical form, so a default field carries no flag and only an opt-out
     * emits showSuggestionsWhenEmpty: false.
     */
    public function showSuggestionsWhenEmpty(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('showSuggestionsWhenEmpty', $condition, true);
    }

    protected function type(): string
    {
        return 'tags-input';
    }

    /**
     * The per-tag remove control has no author setter, so its aria rides the
     * translations bag (ADR-0014 D3), interpolated in the renderer with the tag
     * label. The suggestions-listbox chrome (its accessible name and the
     * no-matches copy) is gated on suggestions being present, since without
     * candidates there is no listbox to name.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $translations = ['remove' => $this->chrome('forms.tag_remove')];

        if (array_key_exists('suggestions', $props)) {
            $translations['suggestions'] = $this->chrome('forms.tag_suggestions');
            $translations['no_suggestions'] = $this->chrome('forms.tag_no_suggestions');
        }

        $props['translations'] = $translations;

        return $props + $this->affixProps();
    }
}
