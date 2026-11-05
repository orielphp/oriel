<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * The mean of a column across the summarized record set, numeric-formatted by default, as in v5.
 */
final class Average extends Summarizer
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
        return ['avg(%s)'];
    }

    /**
     * An average over no numeric values is null, not zero: there is no mean of nothing, and the
     * null omits the key so the cell renders empty.
     *
     * @param  list<mixed>  $values
     */
    #[\Override]
    protected function reduceRecords(array $values): mixed
    {
        $numbers = $this->numbersIn($values);

        return $numbers === [] ? null : array_sum($numbers) / count($numbers);
    }
}
