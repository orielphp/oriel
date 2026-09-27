<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;

/** v5's pivotData(): the columns a BelongsToMany sync writes on every pivot row it keeps or adds. */
trait HasPivotData
{
    /** @var array<string, mixed>|Closure */
    private array|Closure $pivotData = [];

    /**
     * @param  array<string, mixed>|Closure  $data
     */
    public function pivotData(array|Closure $data): static
    {
        $this->pivotData = $data;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPivotData(): array
    {
        $data = $this->evaluate($this->pivotData);

        return is_array($data) ? $data : [];
    }
}
