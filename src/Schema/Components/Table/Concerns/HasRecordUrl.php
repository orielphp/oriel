<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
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

    /**
     * v5's `extraRecordLinkAttributes()`, on the anchor that opens a record. The RAW bag of
     * ADR-0085. One bag for the table, resolved once: v5 evaluates it per record, which Oriel does
     * not carry. A table with no record url draws no anchor, so the bag reaches nothing there, and
     * it is not refused because a resource's table is built before its list page applies the
     * default record url. An `href` is refused: the anchor's address is recordUrl(), and a second
     * one would send a middle click or a new tab somewhere the row click does not go.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraRecordLinkAttributes(array|Closure $attributes, bool $merge = false): static
    {
        if (is_array($attributes)) {
            self::refuseRecordLinkHref($attributes);
        }

        return $this->pushExtraAttributes('recordLink', $attributes, $merge);
    }

    /** @param  array<mixed>  $attributes */
    private static function refuseRecordLinkHref(array $attributes): void
    {
        foreach (array_keys($attributes) as $name) {
            if (is_string($name) && strtolower($name) === 'href') {
                throw new InvalidArgumentException('extraRecordLinkAttributes() cannot carry an href: the record link\'s address is recordUrl(), and a second one would send a middle click or a new tab somewhere the row click does not go. Set the address with recordUrl() and drop the href key.');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function recordLinkAttributeProps(): array
    {
        if (! $this->hasExtraAttributeSlot('recordLink')) {
            return [];
        }

        $this->refuseRecordReadingBag('recordLink', 'record link');

        $attributes = $this->resolvedExtraAttributes('recordLink');

        self::refuseRecordLinkHref($attributes);

        return $attributes === [] ? [] : ['extraRecordLinkAttributes' => (object) $attributes];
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
