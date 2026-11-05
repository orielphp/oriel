<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Concerns\HasExtraInputAttributes;
use Oriel\Oriel\Schema\Concerns\HasAffixes;
use Oriel\Oriel\Schema\Concerns\HasPlaceholder;

/**
 * The wire value is always an array of strings. A tag is added on Enter or a split key;
 * suggestions() drives a filtered listbox anchored to the input. The per-tag remove aria and the
 * listbox chrome ride the translations bag.
 */
final class TagsInput extends Field
{
    use HasAffixes;
    use HasExtraInputAttributes;
    use HasPlaceholder;

    /**
     * An empty list is omitted; the renderer seeds [].
     *
     * @param  array<array-key, mixed>|Closure  $default
     */
    public function default(array|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, []);
    }

    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (is_array($value) && array_is_list($value)) {
            $this->default($value);
        }
    }

    /**
     * Omitted when empty.
     *
     * @param  array<array-key, mixed>|Closure  $suggestions
     */
    public function suggestions(array|Closure $suggestions): static
    {
        return $this->propUnlessResolved('suggestions', $suggestions, []);
    }

    /**
     * Whether the listbox shows every unchosen candidate while the input is empty (the default) or
     * waits for typing. Only the opt-out crosses the wire.
     */
    public function showSuggestionsWhenEmpty(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('showSuggestionsWhenEmpty', $condition, true);
    }

    /**
     * Key names as `event.key` reports them (`','`, `' '`, `'Tab'`), used both to commit on keydown
     * and to split pasted text, as in v5. `separator()` is refused: it stores one delimited string,
     * and there is no save-time shaping step.
     *
     * @param  list<string>|Closure  $keys
     */
    public function splitKeys(array|Closure $keys): static
    {
        return $this->propUnlessResolved('splitKeys', $keys, []);
    }

    /** Presentation only: the stored value is what the reader typed. */
    public function tagPrefix(string|Closure $prefix): static
    {
        return $this->prop('tagPrefix', $prefix);
    }

    /** Presentation only. */
    public function tagSuffix(string|Closure $suffix): static
    {
        return $this->prop('tagSuffix', $suffix);
    }

    /**
     * Chips default to `secondary` where v5's default to `primary`; `color('primary')` gives v5's
     * look. Emitted whenever called: no value means "the absent default".
     */
    public function color(string|Closure $color): static
    {
        return $this->prop('color', $color);
    }

    /** The stored array is the order, so a drag writes the field's own value. */
    public function reorderable(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('reorderable', $condition, false);
    }

    /**
     * The renderer writes a list, so a forged scalar is refused under composition.
     *
     * @return list<mixed>
     */
    #[\Override]
    protected function derivedShapeRules(): array
    {
        return ['array'];
    }

    #[\Override]
    protected function type(): string
    {
        return 'tags-input';
    }

    /**
     * The per-tag remove aria rides the translations bag; the listbox chrome only when there are
     * suggestions.
     *
     * @return array<string, mixed>
     */
    #[\Override]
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
