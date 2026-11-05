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
        return array_sum($this->numbersIn($values));
    }
}
