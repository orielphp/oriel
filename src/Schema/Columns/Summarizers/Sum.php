<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * The total of a column across the summarized record set (ADR-0034 S3).
 * Numeric-formatted by default, as Filament v5's Sum is.
 */
final class Sum extends Summarizer
{
    protected function setUp(): void
    {
        $this->numeric();
    }

    /**
     * @return list<string>
     */
    protected function aggregateExpressions(): array
    {
        return ['sum(%s)'];
    }

    /**
     * @param  list<mixed>  $values
     */
    protected function reduceRecords(array $values): mixed
    {
        return array_sum($this->numbersIn($values));
    }
}
