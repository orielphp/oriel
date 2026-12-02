<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * The total of a column across the summarized record set, numeric-formatted by default, as in v5.
 */
final class Sum extends Summarizer
{
    #[\Override]
    protected function setUp(): void
    {
        $this->numeric();
    }

    /**
     * @return list<string>
     */
    #[\Override]
    protected function aggregateExpressions(): array
    {
        return ['sum(%s)'];
    }

    /**
     * @param  list<mixed>  $values
     */
    #[\Override]
    protected function reduceRecords(array $values): mixed
    {
        $numbers = $this->numbersIn($values);

        // As the SQL path's sum(), NULL over nothing, so the cell is omitted rather than reading 0.
        return $numbers === [] ? null : array_sum($numbers);
    }
}
