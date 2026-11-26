<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Support\GroupedScope;

/**
 * List tabs (ADR-0157): v5's ListRecords::getTabs(), owned by the table, so every endpoint that
 * rebuilds the table reads the active tab from the request as it reads a filter. The tab is the
 * `tab` parameter, namespaced by the query-string identifier. It narrows every read that carries
 * the request (rows, summaries, select-all, a selection, an export, a row's record, a reorder) and
 * never getQuery(), so a resource's record route binding is untouched.
 */
trait HasTabs
{
    /** @var array<string, Tab> */
    private array $tabs = [];

    private ?string $defaultTab = null;

    private ?string $tabBadgesUrl = null;

    /**
     * Keyed by the URL value. A null key (v5's unscoped "All" tab) is PHP's empty string, the tab
     * that narrows nothing. Labels default from the key, as v5's generateTabLabel().
     *
     * @param  array<string|int, Tab>  $tabs
     */
    public function tabs(array $tabs): static
    {
        $this->tabs = [];

        foreach ($tabs as $key => $tab) {
            $this->tabs[(string) $key] = $tab;
        }

        return $this;
    }

    /** v5's getDefaultActiveTab(); the first key when never called. Null is the empty-string tab. */
    public function defaultTab(string|int|null $key): static
    {
        $this->defaultTab = (string) $key;

        return $this;
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return $this->tabs;
    }

    /** @internal Set by the page whose tab badges endpoint answers this table. */
    public function tabBadgesUrl(string $url): static
    {
        $this->tabBadgesUrl = $url;

        return $this;
    }

    public function hasLazyLoadedTabBadges(): bool
    {
        return array_any($this->tabs, static fn (Tab $tab): bool => $tab->isBadgeLazyLoaded());
    }

    /**
     * The lazy badges only, by tab key, for the tab badges endpoint: one evaluation per lazy tab,
     * as v5's getLazyLoadedTabBadges(). A tab whose badge resolves empty is left out.
     *
     * @return array<string, object>
     */
    public function lazyTabBadges(): array
    {
        $badges = [];

        foreach ($this->tabs as $key => $tab) {
            if (! $tab->isVisible() || ! $tab->isBadgeLazyLoaded()) {
                continue;
            }

            $badge = $tab->tableTabProps($this->id, $this->tabBadgeQuery($tab), withLazyBadge: true)['badge'] ?? null;

            if (is_object($badge)) {
                $badges[$key] = $badge;
            }
        }

        return $badges;
    }

    /**
     * The declared tab the state names, else the default; null for a key no tab declares, which
     * narrows nothing and marks nothing, as v5's modifyQueryWithActiveTab(). An empty value (the
     * client writes `tab=`, which Laravel reads as null) is the empty-string tab.
     *
     * @param  array<string, mixed>  $state
     */
    private function activeTabKey(array $state): ?string
    {
        if ($this->tabs === []) {
            return null;
        }

        if (! array_key_exists('tab', $state)) {
            return $this->defaultTab ?? (string) array_key_first($this->tabs);
        }

        $requested = $state['tab'] ?? '';

        return is_string($requested) && array_key_exists($requested, $this->tabs) ? $requested : null;
    }

    /**
     * The table's scoped query with the request's tab applied: what every read that carries the
     * request starts from.
     *
     * @return Builder<covariant Model>|null
     */
    private function tabbedQuery(Request $request, bool $isResolvingRecord = false): ?Builder
    {
        $query = $this->scopedQuery($isResolvingRecord);

        if ($query === null) {
            return null;
        }

        $key = $this->activeTabKey($this->tableState($request));

        if ($key !== null) {
            $this->applyTab($query, $this->tabs[$key], $isResolvingRecord);
        }

        return $query;
    }

    /**
     * @return Builder<covariant Model>
     */
    private function requireTabbedQuery(Request $request): Builder
    {
        return $this->tabbedQuery($request) ?? throw new LogicException(sprintf('The table "%s" has no query() to read.', $this->id));
    }

    /** @param  Builder<covariant Model>  $query */
    private function applyTab(Builder $query, Tab $tab, bool $isResolvingRecord = false): void
    {
        GroupedScope::run($query, static function (Builder $scoped) use ($tab, $isResolvingRecord): void {
            $tab->modifyQuery($scoped, $isResolvingRecord);
        });
    }

    /**
     * What a badge closure receives as `query`: the scoped query, its tab applied, and none of the
     * reader's search or filters, so a count respects the table's scopes as v5's own counts
     * (written against the model) do not.
     *
     * @return Builder<covariant Model>|null
     */
    private function tabBadgeQuery(Tab $tab): ?Builder
    {
        $query = $this->scopedQuery();

        if ($query !== null) {
            $this->applyTab($query, $tab);
        }

        return $query;
    }

    private function assertTabsAreServable(): void
    {
        if ($this->tabs === []) {
            return;
        }

        if ($this->records !== null) {
            throw new LogicException(sprintf('The table "%s" declares tabs() and is fed by a records() array, which reads no request state, so a tab could never be chosen. Feed it with query(), or with a records() closure, which receives $activeTab.', $this->id));
        }

        if ($this->defaultTab !== null && ! array_key_exists($this->defaultTab, $this->tabs)) {
            throw new InvalidArgumentException(sprintf('The default tab "%s" of the table "%s" is not one of its tabs().', $this->defaultTab, $this->id));
        }

        foreach ($this->tabs as $key => $tab) {
            if ($tab->hasQueryModification() && ($key === '' || $this->query === null)) {
                throw new LogicException(sprintf(
                    'The tab "%s" of the table "%s" calls query(), which %s.',
                    $key,
                    $this->id,
                    $key === '' ? 'never runs on the empty-key tab: v5 applies no scope while the active tab is blank. Key the tab' : 'only narrows a query(), and the table is fed by a records() closure. Read $activeTab inside the closure',
                ));
            }
        }

        if ($this->hasLazyLoadedTabBadges() && $this->tabBadgesUrl === null) {
            throw new LogicException(sprintf('The table "%s" has a lazyLoadedBadge() tab, and no page endpoint serves it: register its page with Page::route(), its resource with Resource::routes(), whose list page gets the tab badges endpoint, or its relation manager with routes(). A table on a resource\'s create, edit or view page has none, so drop lazyLoadedBadge() there.', $this->id));
        }
    }

    /**
     * `tabs` in declaration order, the active one marked, and the endpoint lazy badges are asked
     * at. Nothing without tabs.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function tabsProps(array $state): array
    {
        if ($this->tabs === []) {
            return [];
        }

        $active = $this->activeTabKey($state);
        $items = [];

        foreach ($this->tabs as $key => $tab) {
            if (! $tab->isVisible()) {
                continue;
            }

            $props = $tab->tableTabProps($this->id, $this->tabBadgeQuery($tab));
            $label = $props['label'] ?? (string) Str::of($key)->replace(['_', '-'], ' ')->ucfirst();

            if ($label === '') {
                throw new InvalidArgumentException(sprintf('The empty-key tab of the table "%s" has no label, and a label is a tab\'s only accessible name: pass one to Tab::make().', $this->id));
            }

            $items[] = ['key' => $key, ...$props, 'label' => $label, ...($key === $active ? ['active' => true] : [])];
        }

        $props = ['tabs' => $items];

        if ($this->tabBadgesUrl !== null && $this->hasLazyLoadedTabBadges()) {
            $props['tabBadgesUrl'] = $this->tabBadgesUrl;
        }

        return $props;
    }
}
