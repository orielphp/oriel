<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * recordUrl()'s closure runs once per row with `record` (a Model or an array); a non-null result
 * sets `_url`. openRecordUrlInNewTab evaluates once and becomes the table-level
 * `recordUrlOpensInNewTab`. The url may carry only `{key}`, checked on a literal at registration
 * and on a closure's result at serialization; substituted server side, since the row key is in
 * hand.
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
     * Only when recordUrl() was never called: the List page routes rows to the edit page this way;
     * `recordUrl(null)` suppresses it.
     */
    public function defaultRecordUrl(string|Closure $url): static
    {
        return $this->recordUrlWasSet ? $this : $this->recordUrl($url);
    }

    /**
     * Off by default. The query string rides the url in the open, so Oriel needs no opaque session
     * handle (the consumer mints one because its filters are not in the URL).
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
