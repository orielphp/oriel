<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

/**
 * The whole text-display surface, composed once and used by BOTH TextColumn and
 * TextEntry (ADR-0049 Part B).
 *
 * WHY THIS EXISTS. ADR-0036 E1 extracted the display concerns a Column and an
 * Entry share, and its contract was "extraction, never duplication". The
 * TEXT-specific half was missed: date(), dateTime(), numeric(), badge(), color(),
 * limit() and both cellDecoration() halves were copied verbatim into TextColumn
 * and TextEntry, and TextEntry's own docblock asserted the opposite. Image, icon
 * and colour were extracted correctly; text was the one hole, and it was found
 * only when ADR-0049 went to add eight more tuners to it and would have had to
 * write each of them twice.
 *
 * The extraction carries ADR-0036's own contract: both existing suites stay green
 * UNCHANGED, and the wire is byte identical across it. TextColumnEntryParityTest
 * is the enforceable half, asserting the two surfaces emit the same keys for the
 * same configuration, so a future tuner cannot quietly land on one of them.
 *
 * Filament v5 duplicates this same surface across its own Tables and Infolists
 * packages (two near-identical CanFormatState traits, plus a third for
 * summarizers, verified at v5.7.5). Sharing it is Oriel going past v5 rather than
 * matching it, which is what the parity row claims and what this makes true.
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
        // Checked here rather than in a setter because the conflicting call may
        // come after html(), and here is the one point both surfaces pass through
        // exactly once per serialization, with or without any rows.
        $this->guardHtmlCombinations();

        return $this->textStyleProps()
            + $this->truncationProps()
            + $this->textIconProps()
            + $this->copyDisplayProps();
    }

    /**
     * The wire value. Rich content takes the ADR-0053 markup key and nothing else;
     * everything else is the shared scalar-or-decorated rule (ADR-0024 D2).
     *
     * This override lands on TextColumn and TextEntry through the trait rather
     * than on each of them, which is the whole point of this concern: an html()
     * that worked on one surface and not the other is exactly the fork
     * TextColumnEntryParityTest exists to prevent.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        if (! $this->isHtml()) {
            return parent::serializeCell($value, $record);
        }

        return $this->htmlCell($value, $record);
    }

    /**
     * Every per-record text decoration, in one canonical assembly. The caller
     * merges this onto the base decoration (a closure tooltip, a closure url),
     * which is the only line TextColumn and TextEntry each write for themselves:
     * PHP resolves `parent::` against a class, so the two-line wiring cannot live
     * in a trait, and the parity test above is what keeps the two honest.
     *
     * @return array<string, mixed>
     */
    protected function textCellDecoration(mixed $value, mixed $record): array
    {
        return $this->textStyleCellDecoration($value, $record)
            + $this->textIconCellDecoration($value, $record)
            + $this->dateTimeCellDecoration($value, $record);
    }
}
