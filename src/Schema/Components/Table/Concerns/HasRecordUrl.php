<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;

/**
 * Whole-row navigation (ADR-0017 D5). recordUrl()'s closure evaluates once
 * per row, with `record` injected (a Model on the query() path, an array on
 * the records() path); a non-null result reserves `_url` beside `_key` on
 * that row. openRecordUrlInNewTab evaluates once, table level, with no
 * record, and becomes an ordinary additive `recordUrlOpensInNewTab` prop:
 * it is not part of the reserved row-level pair.
 */
trait HasRecordUrl
{
    private string|Closure|null $recordUrl = null;

    private bool|Closure|null $openRecordUrlInNewTab = null;

    public function recordUrl(string|Closure|null $url, bool|Closure|null $shouldOpenInNewTab = null): static
    {
        $this->recordUrl = $url;

        if ($shouldOpenInNewTab !== null) {
            $this->openRecordUrlInNewTab = $shouldOpenInNewTab;
        }

        return $this;
    }

    public function openRecordUrlInNewTab(bool|Closure $condition = true): static
    {
        $this->openRecordUrlInNewTab = $condition;

        return $this;
    }
}
