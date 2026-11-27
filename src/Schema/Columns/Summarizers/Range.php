<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The lowest and highest value in a column, rendered as one "low - high" string. Range declares
 * two aggregate expressions, so it folds into the single combined select and never needs a
 * second query.
 */
final class Range extends Summarizer
{
    /** v5's table defaults, which its minimalDateTimeDifference() formats with. */
    private const string DATE_FORMAT = 'M j, Y';

    private const string DATE_TIME_FORMAT = 'M j, Y H:i:s';

    private bool $isMinimalDateTimeDifference = false;

    /**
     * v5's date range: the two days when they differ, the two times when they fall on one day,
     * and one value when they are equal.
     */
    public function minimalDateTimeDifference(): static
    {
        $this->isMinimalDateTimeDifference = true;

        return $this;
    }

    /**
     * @return list<string>
     */
    #[\Override]
    protected function aggregateExpressions(): array
    {
        return ['min(%s)', 'max(%s)'];
    }

    /**
     * @param  list<mixed>  $values  the min and the max, in that order
     */
    #[\Override]
    public function reduce(array $values): mixed
    {
        return $this->join($values[0] ?? null, $values[1] ?? null);
    }

    /**
     * @param  list<mixed>  $values
     */
    #[\Override]
    protected function reduceRecords(array $values): mixed
    {
        $present = array_values(array_filter($values, static fn (mixed $value): bool => $value !== null));

        if ($present === []) {
            return null;
        }

        return $this->join(min($present), max($present));
    }

    /**
     * Both bounds go through the summarizer's own formatting before joining, so money() or
     * numeric() applies to each end. Equal bounds collapse to the single value.
     */
    private function join(mixed $low, mixed $high): ?string
    {
        if ($low === null && $high === null) {
            return null;
        }

        if ($this->isMinimalDateTimeDifference) {
            return $this->joinDates($low ?? $high, $high ?? $low);
        }

        $lowText = $this->prefixText().$this->formatValue($low ?? $high).$this->suffixText();
        $highText = $this->prefixText().$this->formatValue($high ?? $low).$this->suffixText();

        return $lowText === $highText ? $lowText : $lowText.' - '.$highText;
    }

    private function joinDates(mixed $low, mixed $high): ?string
    {
        if (! (is_string($low) || $low instanceof DateTimeInterface) || ! (is_string($high) || $high instanceof DateTimeInterface)) {
            return null;
        }

        $from = CarbonImmutable::make($low);
        $to = CarbonImmutable::make($high);

        if ($from === null || $to === null) {
            return null;
        }

        $fromDate = $from->translatedFormat(self::DATE_FORMAT);
        $toDate = $to->translatedFormat(self::DATE_FORMAT);

        if ($fromDate !== $toDate) {
            return $fromDate.' - '.$toDate;
        }

        $fromDateTime = $from->translatedFormat(self::DATE_TIME_FORMAT);
        $toDateTime = $to->translatedFormat(self::DATE_TIME_FORMAT);

        return $fromDateTime === $toDateTime ? $fromDateTime : $fromDateTime.' - '.$toDateTime;
    }

    /**
     * join() formats the bounds, so this must not format again (it would read a number out of "10
     * - 20") nor re-apply the prefix and suffix.
     */
    #[\Override]
    public function format(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
