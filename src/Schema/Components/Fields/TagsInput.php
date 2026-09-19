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

    /**
     * Keys that commit the typed text as a tag, beside Enter. v5's vocabulary
     * is KEY NAMES as `event.key` reports them — `[',', ' ']`, and `'Tab'` —
     * rather than characters, and it uses the same list twice: to commit on
     * keydown and, escaped into one alternation, to SPLIT pasted text
     * (`forms/resources/js/components/tags-input.js:76,91-99`, v5.8.2
     * `7f52d19`). Both halves are ported.
     *
     * `separator()` is NOT here and is refused with its reason on the parity
     * row: it dehydrates the array into one delimited string, and Oriel has no
     * save-time shaping step to do that in (ADR-0005).
     *
     * @param  list<string>|Closure  $keys
     */
    public function splitKeys(array|Closure $keys): static
    {
        return $this->propUnlessResolved('splitKeys', $keys, []);
    }

    /**
     * A fixed string drawn before each tag's text, mirroring v5's
     * `tagPrefix()`. Presentation only: it never reaches the stored value, so
     * a prefixed tag submits exactly what the reader typed.
     */
    public function tagPrefix(string|Closure $prefix): static
    {
        return $this->prop('tagPrefix', $prefix);
    }

    /** `tagPrefix()`'s twin, drawn after the text. Presentation only, likewise. */
    public function tagSuffix(string|Closure $suffix): static
    {
        return $this->prop('tagSuffix', $suffix);
    }

    /**
     * The tag chips' colour, from the shared vocabulary (ADR-0008).
     *
     * DIVERGENCE, stated because it is a default rather than a capability:
     * v5's tags default to `primary` (`forms/src/Components/TagsInput.php:229`)
     * and Oriel's chips are `secondary`. Matching v5 would repaint every tags
     * input already shipped, for a default nobody asked to change, so the
     * DEFAULT stays and the SETTER is complete — `color('primary')` gets v5's
     * look and every other name in the vocabulary works too.
     *
     * That is also why this emits whenever it is called rather than minimising
     * a default away: there is no value of this prop that means "what Oriel
     * draws when it is absent", so omitting one would make that name inert.
     */
    public function color(string|Closure $color): static
    {
        return $this->prop('color', $color);
    }

    /**
     * Let the reader drag tags into a different order, mirroring v5's
     * `reorderable()`. The stored array is the order, so a drag is a write to
     * the field's own value rather than anything the server arbitrates.
     */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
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
