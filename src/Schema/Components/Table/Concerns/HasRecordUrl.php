<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * Whole-row navigation (ADR-0017 D5). recordUrl()'s closure evaluates once
 * per row, with `record` injected (a Model on the query() path, an array on
 * the records() path); a non-null result reserves `_url` beside `_key` on
 * that row. openRecordUrlInNewTab evaluates once, table level, with no
 * record, and becomes an ordinary additive `recordUrlOpensInNewTab` prop:
 * it is not part of the reserved row-level pair.
 *
 * PLACEHOLDER (amendment 2026-07-26). The url may carry {key} and nothing
 * else, the same PlaceholderScope::Row contract Column::url() and a row
 * action obey, asserted twice per the ADR-0017 2026-07-25 amendment: once at
 * registration for a literal, and once at serialization for the string a
 * Closure resolves to. Substitution happens SERVER side here, unlike a column
 * url, because a row url is already resolved per row into `_url` and the row's
 * key is in hand at that point; the observable behaviour is identical.
 */
trait HasRecordUrl
{
    private string|Closure|null $recordUrl = null;

    private bool $recordUrlWasSet = false;

    private bool|Closure|null $openRecordUrlInNewTab = null;

    private bool|Closure $recordUrlCarriesState = false;

    public function recordUrl(string|Closure|null $url, bool|Closure|null $shouldOpenInNewTab = null): static
    {
        if (is_string($url)) {
            PlaceholderScope::Row->assert($url);
        }

        $this->recordUrl = $url;
        $this->recordUrlWasSet = true;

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

    /**
     * Applies only when recordUrl() was never called (ADR-0029 R5): the
     * resource List page routes rows to the edit page through this, and an
     * author suppresses that default with an explicit recordUrl(null).
     */
    public function defaultRecordUrl(string|Closure $url): static
    {
        return $this->recordUrlWasSet ? $this : $this->recordUrl($url);
    }

    /**
     * Whether each row's `_url` carries the table's current logical query
     * string, so the record page it opens can resolve the set the reader came
     * from (ADR-0075 D2). Off by default: a bare record url is what every table
     * has today and keeps working untouched.
     *
     * THIS IS WHY ORIEL NEEDS NO TOKEN. The live consumer mints an opaque
     * session-backed handle for its search and threads that, because its judging
     * screens do not carry their filters in the URL; Oriel's do, and have since
     * ADR-0011. The ride-along IS the handle, in the open — addressable,
     * shareable, and unable to expire out from under a reader.
     */
    public function recordUrlCarriesState(bool|Closure $condition = true): static
    {
        $this->recordUrlCarriesState = $condition;

        return $this;
    }

    private function carriesStateOnRecordUrl(): bool
    {
        return (bool) $this->evaluate($this->recordUrlCarriesState);
    }
}
