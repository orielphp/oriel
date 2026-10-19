<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * The lowest and highest value in a column, rendered as one "low - high" string. Range declares
 * two aggregate expressions, so it folds into the single combined select where v5 cannot: v5's
 * getSelectStatements() returns one statement per summarizer, so its Range always runs a second
 * query.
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
     * Both bounds go through the summarizer's own formatting before joining, so money() or
     * numeric() applies to each end. Equal bounds collapse to the single value.
     */
    private function join(mixed $low, mixed $high): ?string
    {
        if ($low === null && $high === null) {
            return null;
        }

        $lowText = $this->prefixText().$this->formatValue($low ?? $high).$this->suffixText();
        $highText = $this->prefixText().$this->formatValue($high ?? $low).$this->suffixText();

        return $lowText === $highText ? $lowText : $lowText.' - '.$highText;
    }

    /**
     * join() formats the bounds, so this must not format again (it would read a number out of "10
     * - 20") nor re-apply the prefix and suffix.
     */
    public function format(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
