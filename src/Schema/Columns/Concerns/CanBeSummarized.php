<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns\Concerns;

use Illuminate\Support\Arr;
use Oriel\Oriel\Schema\Columns\Summarizers\Summarizer;

/**
 * A column's footer summaries (ADR-0034 S3a). The Filament v5 concern name and
 * signature: summarize() takes one summarizer or an array of them, and several
 * on one column stack inside that column's single footer cell.
 *
 * The summarizers live on the column but are COMPUTED by the table, because
 * only the table holds the filtered query the ADR-0034 S1 invariant requires
 * them to derive from. A column never queries anything itself.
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
