<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;
use Oriel\Oriel\Schema\Concerns\HasAffixes;

/**
 * A text entry, the infolist sibling of TextColumn. Every formatter and decoration is the shared
 * HasTextDisplay implementation, and TextColumnEntryParityTest fails if the two fork.
 *
 * Array display is entry-only and the full v5 surface: listWithLineBreaks() and bulleted() are pure
 * serialization, while limitList() and expandableLimitedList() carry client-side expand state, the
 * one interaction in an otherwise read-only family.
 */
final class TextEntry extends Entry
{
    use HasAffixes;
    use HasTextDisplay;

    private bool|Closure $isProse = false;

    protected bool|Closure $listWithLineBreaks = false;

    protected bool|Closure $bulleted = false;

    protected int|Closure|null $limitList = null;

    protected bool|Closure $expandableLimitedList = false;

    #[\Override]
    protected function type(): string
    {
        return 'text-entry';
    }

    /**
     * v5's prose(): long text set in the typographic treatment markdown() and html() already get
     * (`fi-prose`), for a plain text entry.
     */
    public function prose(bool|Closure $condition = true): static
    {
        $this->isProse = $condition;

        return $this;
    }

    /** Renders an array value as one line per item. */
    public function listWithLineBreaks(bool|Closure $condition = true): static
    {
        $this->listWithLineBreaks = $condition;

        return $this;
    }

    /** Renders an array value as a bulleted list, implying listWithLineBreaks, as in v5. */
    public function bulleted(bool|Closure $condition = true): static
    {
        $this->bulleted = $condition;

        return $this;
    }

    /** Shows only the first N items of an array value. */
    public function limitList(int|Closure|null $limit = 3): static
    {
        $this->limitList = $limit;

        return $this;
    }

    /** Lets the reader expand a list truncated by limitList(). */
    public function expandableLimitedList(bool|Closure $condition = true): static
    {
        $this->expandableLimitedList = $condition;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function entryDisplayProps(): array
    {
        $props = $this->textDisplayProps();

        if ((bool) $this->evaluate($this->isProse)) {
            $props['prose'] = true;
        }

        if ((bool) $this->evaluate($this->listWithLineBreaks)) {
            $props['listWithLineBreaks'] = true;
        }

        if ((bool) $this->evaluate($this->bulleted)) {
            $props['bulleted'] = true;
        }

        $limitList = $this->limitList === null ? null : $this->evaluate($this->limitList);

        if (is_int($limitList) && $limitList > 0) {
            $props['limitList'] = $limitList;

            if ((bool) $this->evaluate($this->expandableLimitedList)) {
                $props['expandableLimitedList'] = true;
            }
        }

        return $props;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps() + $this->affixProps();
        $hidden = $this->hiddenListItems($props);

        if ($hidden > 0) {
            // trans_choice with the count, as v5 prints these three, so a locale may pluralize.
            $props['translations'] = isset($props['expandableLimitedList'])
                ? [
                    'expandList' => trans_choice('oriel::schemas.text_entry_expand_list', $hidden, ['count' => $hidden]),
                    'collapseList' => trans_choice('oriel::schemas.text_entry_collapse_list', $hidden, ['count' => $hidden]),
                ]
                : ['moreListItems' => trans_choice('oriel::schemas.text_entry_more_list_items', $hidden, ['count' => $hidden])];
        }

        return $props;
    }

    /**
     * How many items limitList() cuts from the list on the wire, as v5's `$stateOverListLimitCount`.
     *
     * @param  array<string, mixed>  $props
     */
    private function hiddenListItems(array $props): int
    {
        $limit = $props['limitList'] ?? null;
        $value = $props['value'] ?? null;

        return is_int($limit) && is_array($value) ? max(count($value) - $limit, 0) : 0;
    }
}
