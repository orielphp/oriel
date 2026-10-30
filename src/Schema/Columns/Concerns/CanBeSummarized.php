<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Illuminate\Support\Arr;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;

/**
 * A column's footer summaries, under v5's concern name and signature: summarize() takes one
 * summarizer or an array, and several stack in the column's footer cell. They live on the
 * column but the table computes them, because only the table holds the filtered query they must
 * derive from.
 */
trait CanBeSummarized
{
    /** @var list<Summarizer> */
    private array $summarizers = [];

    /**
     * @param  Summarizer|array<Summarizer>  $summarizers
     */
    public function summarize(Summarizer|array $summarizers): static
    {
        $this->summarizers = array_values(Arr::wrap($summarizers));

        return $this;
    }

    /** @return list<Summarizer> */
    public function summarizers(): array
    {
        return $this->summarizers;
    }

    public function hasSummarizers(): bool
    {
        return $this->summarizers !== [];
    }
}
