<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use Oriel\Oriel\Schema\Concerns\Display\HasTextDisplay;
use Oriel\Oriel\Schema\Concerns\HasAffixes;

/**
 * A text entry (ADR-0036 E3), the infolist sibling of TextColumn.
 *
 * Every formatter and decoration below is the SHARED implementation both types
 * use, and as of ADR-0049 Part B that is finally true: until then the docblock
 * said so while date(), dateTime(), numeric(), badge(), color() and limit() were
 * copied verbatim into both classes. They live in HasTextDisplay now, and
 * TextColumnEntryParityTest fails if they ever fork again.
 *
 * What is genuinely entry-only stays here. Array display is the full v5 surface:
 * listWithLineBreaks() and bulleted() are pure serialization, while limitList()
 * and expandableLimitedList() carry client-side expand state, which makes them
 * the one interaction inside an otherwise read-only family.
 */
final class TextEntry extends Entry
{
    use HasAffixes;
    use HasTextDisplay;

    protected bool|Closure $listWithLineBreaks = false;

    protected bool|Closure $bulleted = false;

    protected int|Closure|null $limitList = null;

    protected bool|Closure $expandableLimitedList = false;

    protected function type(): string
    {
        return 'text-entry';
    }

    /** Renders an array value as one line per item. */
    public function listWithLineBreaks(bool|Closure $condition = true): static
    {
        $this->listWithLineBreaks = $condition;

        return $this;
    }

    /** Renders an array value as a bulleted list. Implies listWithLineBreaks in v5. */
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
    protected function entryDisplayProps(): array
    {
        $props = $this->textDisplayProps();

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
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        return parent::cellDecoration($value, $record) + $this->textCellDecoration($value, $record);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        return parent::resolveProps() + $this->affixProps();
    }
}
