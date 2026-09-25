<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

/**
 * The whole text-display surface, composed once and used by both TextColumn and TextEntry.
 * TextColumnEntryParityTest asserts the two emit the same keys for the same configuration, so a
 * new tuner cannot land on one alone. v5 duplicates this surface across its Tables and Infolists
 * packages (two near-identical CanFormatState traits, plus one for summarizers); sharing it goes
 * past v5.
 */
trait HasTextDisplay
{
    use CanBeCopied;
    use FormatsDateTimeState;
    use FormatsNumericState;
    use HasTextIcon;
    use RendersHtmlState;
    use StylesDisplayText;
    use TruncatesDisplayText;

    /**
     * Every static text-display key, in one canonical assembly so a column and an
     * entry cannot disagree about when a key appears.
     *
     * @return array<string, mixed>
     */
    protected function textDisplayProps(): array
    {
        // Checked here rather than in a setter because the conflicting call may come after html(),
        // and here is the one point both surfaces pass exactly once per serialization, with or
        // without rows.
        $this->guardHtmlCombinations();

        return $this->textStyleProps()
            + $this->truncationProps()
            + $this->textIconProps()
            + $this->copyDisplayProps();
    }

    /**
     * The wire value. Rich content takes the `html` markup key and nothing else; everything else
     * follows the scalar-or-decorated rule. Landed through the trait so html() cannot work on one
     * surface and not the other.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        if (! $this->isHtml()) {
            return parent::serializeCell($value, $record);
        }

        return $this->htmlCell($value, $record);
    }

    /**
     * Every per-record text decoration, in one canonical assembly, merged onto the base decoration
     * (a closure tooltip or url) by the override below. A trait is inlined into the composing
     * class, so `parent::` resolves against Column or Entry.
     *
     * @return array<string, mixed>
     */
    protected function textCellDecoration(mixed $value, mixed $record): array
    {
        return $this->textStyleCellDecoration($value, $record)
            + $this->textIconCellDecoration($value, $record)
            + $this->dateTimeCellDecoration($value, $record);
    }

    /**
     * @return array<string, mixed>
     */
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        return parent::cellDecoration($value, $record) + $this->textCellDecoration($value, $record);
    }
}
