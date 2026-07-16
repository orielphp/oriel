<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The mutually exclusive data sources (ADR-0011): query() for a dynamic,
 * request-driven page of records, or records() for a static single page. The
 * serializer picks the branch; this concern owns the two setters and their
 * exclusivity guard.
 */
trait HasQuery
{
    /** @var Builder<covariant Model>|null */
    private ?Builder $query = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $records = null;

    /**
     * The dynamic data source. Mutually exclusive with records(). It accepts a
     * builder for any model, since the table reads only declared column
     * attributes and never depends on the concrete model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function query(Builder $query): static
    {
        if ($this->records !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        $this->query = $query;

        return $this;
    }

    /**
     * The static data source. Each row is an associative array of column data,
     * optionally carrying a "_key" row key (its list position is used
     * otherwise). Mutually exclusive with query().
     *
     * @param  array<array<string, mixed>>  $records
     */
    public function records(array $records): static
    {
        if ($this->query !== null) {
            throw new InvalidArgumentException('A table takes either query() or records(), never both.');
        }

        $this->records = array_values($records);

        return $this;
    }
}
