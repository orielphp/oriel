<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * The lowest and highest value in a column (ADR-0034 S3), rendered as one
 * "low - high" string.
 *
 * Range declares TWO aggregate expressions, which is why Oriel folds it into the
 * single combined select (ADR-0034 S2a) where Filament v5 cannot: v5's
 * getSelectStatements() contract returns one statement per summarizer, so its
 * Range always runs a second query. Declaring a list instead costs nothing and
 * keeps the "two aggregate queries per render" figure true even for a table
 * summarized by Range.
 */
final class Range extends Summarizer
{
    /**
     * @return list<string>
     */
    protected function aggregateExpressions(): array
    {
        return ['min(%s)', 'max(%s)'];
    }

    /**
     * @param  list<mixed>  $values  the min and the max, in that order
     */
    public function reduce(array $values): mixed
    {
        return $this->join($values[0] ?? null, $values[1] ?? null);
    }

    /**
     * @param  list<mixed>  $values
     */
    protected function reduceRecords(array $values): mixed
    {
        $present = array_values(array_filter($values, static fn (mixed $value): bool => $value !== null));

        if ($present === []) {
            return null;
        }

        return $this->join(min($present), max($present));
    }

    /**
     * Both bounds go through the summarizer's own formatting before joining, so
     * money() or numeric() applies to each end rather than to the joined string.
     * A range whose bounds are equal collapses to the single value.
     */
    private function join(mixed $low, mixed $high): ?string
    {
        if ($low === null && $high === null) {
            return null;
        }

        $lowText = $this->prefix.$this->formatValue($low ?? $high).$this->suffix;
        $highText = $this->prefix.$this->formatValue($high ?? $low).$this->suffix;

        return $lowText === $highText ? $lowText : $lowText.' - '.$highText;
    }

    /**
     * Range formats its own bounds inside join(), so the outer format() must not
     * format again (it would try to read a number out of "10 - 20") nor re-apply
     * the prefix and suffix.
     */
    public function format(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
