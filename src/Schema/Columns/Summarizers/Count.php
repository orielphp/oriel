<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Summarizers;

/**
 * How many records carry a value in this column (ADR-0034 S3). Not numeric
 * formatted by default, matching Filament v5, since a count is already an
 * integer and thousands separators on a row count read oddly.
 *
 * SQL count() and the in-memory twin agree on the same rule: a null does not
 * count, a zero or an empty string does.
 */
final class Count extends Summarizer
{
    /**
     * @return list<string>
     */
    protected function aggregateExpressions(): array
    {
        return ['count(%s)'];
    }

    /**
     * @param  list<mixed>  $values
     */
    protected function reduceRecords(array $values): mixed
    {
        return count(array_filter($values, static fn (mixed $value): bool => $value !== null));
    }
}
