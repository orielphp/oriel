<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Tabs;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\DerivesKeyFromLabel;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\InheritsColumns;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Enums\IconPosition;

/**
 * A label, its own schema and grid (one column, or the Tabs container's), an icon and a badge.
 * Its node key is derived from the label when unset, so it stays stable when a visible()
 * condition removes another tab. Handed to a table's tabs() instead, it is a list tab: no schema,
 * a query() that narrows the table, and a badge that may be lazy loaded (ADR-0157).
 */
final class Tab extends Component implements DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use CanReceiveExtraAttributes;
    use DerivesKeyFromLabel;
    use HasInlineLabel;
    use HasLabel;
    use InheritsColumns;

    /** @var array<string, mixed> */
    private array $badge = [];

    private ?Closure $modifyQueryUsing = null;

    private bool|Closure $excludeQueryWhenResolvingRecord = false;

    private bool|Closure $isBadgeLazyLoaded = false;

    private bool $isBadgeWithheld = false;

    #[\Override]
    public static function make(?string $label = null): static
    {
        $tab = self::instantiate();

        if ($label !== null) {
            $tab->label($label);
        }

        $tab->configure();

        return $tab;
    }

    /** Resolved by the renderer's registry, which warns and skips an unknown name. */
    public function icon(string|Closure $icon): static
    {
        return $this->propUnlessResolved('icon', $icon, null);
    }

    /** "before" is the default and omitted. */
    public function iconPosition(string $position): static
    {
        if (! in_array($position, ['before', 'after'], true)) {
            throw new InvalidArgumentException(sprintf('A tab icon position must be "before" or "after", not "%s".', $position));
        }

        return $this->propUnless('iconPosition', $position, 'before');
    }

    /**
     * Refused: the label is the tab's only accessible name, and the renderer does not yet fall
     * back to the icon.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on a tab: the tab strip\'s label is the tab\'s only accessible name today. Rendering an icon-only tab from this flag needs the renderer to read hiddenLabel, which it does not yet.');
    }

    /** Numbers are cast to string, as in v5, so the renderer never formats them. */
    public function badge(string|int|float|Closure $badge): static
    {
        return $this->setBadge('label', $badge);
    }

    /** Only with a badge; "primary" is omitted. */
    public function badgeColor(string|Closure $color): static
    {
        return $this->setBadge('color', $color);
    }

    public function badgeIcon(string $icon): static
    {
        return $this->setBadge('icon', $icon);
    }

    /** "before" is the default and omitted; a closure also receives the badge. */
    public function badgeIconPosition(IconPosition|string|Closure|null $position): static
    {
        return $this->setBadge('iconPosition', $position);
    }

    /** v5's HasBadgeTooltip: only with a badge, and a closure also receives the badge. */
    public function badgeTooltip(string|Closure $tooltip): static
    {
        return $this->setBadge('tooltip', $tooltip);
    }

    /** A list tab's scope on its table's query, v5's alias of modifyQueryUsing(). */
    public function query(?Closure $callback): static
    {
        return $this->modifyQueryUsing($callback);
    }

    /**
     * Receives `query` and narrows it in place, as a table's own modifyQueryUsing() does; what it
     * adds to the where clause is grouped, so an orWhere cannot widen the table.
     */
    public function modifyQueryUsing(?Closure $callback): static
    {
        $this->modifyQueryUsing = $callback;

        return $this;
    }

    /**
     * v5's escape for a row action resolving its record outside the tab. Never on a tab that
     * enforces authorization: the record then resolves without its scope.
     */
    public function excludeQueryWhenResolvingRecord(bool|Closure $condition = true): static
    {
        $this->excludeQueryWhenResolvingRecord = $condition;

        return $this;
    }

    /**
     * The badge is asked once the page has drawn: a table's tab through the table's tab badges
     * endpoint, a layout tab through the page's deferred follow-up, naming `badge:{key}`.
     */
    public function lazyLoadedBadge(bool|Closure $condition = true): static
    {
        $this->isBadgeLazyLoaded = $condition;

        return $this;
    }

    #[\Deprecated('Use lazyLoadedBadge(): deferBadge() is v5.9\'s name, kept by v5 as an alias.')]
    public function deferBadge(bool|Closure $condition = true): static
    {
        return $this->lazyLoadedBadge($condition);
    }

    /**
     * Leaves a layout tab's badge out of this response. Framework-internal: called by `Page`.
     *
     * @internal
     */
    public function withholdBadge(): void
    {
        $this->isBadgeWithheld = isset($this->badge['label']);
    }

    /** @internal */
    public function hasQueryModification(): bool
    {
        return $this->modifyQueryUsing !== null;
    }

    /**
     * @internal
     *
     * @param  Builder<covariant Model>  $query  narrowed in place
     */
    public function modifyQuery(Builder $query, bool $isResolvingRecord = false): void
    {
        if ($this->modifyQueryUsing === null || ($isResolvingRecord && (bool) $this->evaluate($this->excludeQueryWhenResolvingRecord))) {
            return;
        }

        $result = $this->evaluate($this->modifyQueryUsing, ['query' => $query]);

        if ($result !== null && $result !== $query) {
            throw new InvalidArgumentException(sprintf(
                'The query() closure of the tab "%s" must return the builder it was given or nothing; it returned %s. It narrows the table\'s query in place, so a different builder would slip out from under the tab.',
                $this->labelText(),
                $result instanceof Builder ? 'another builder' : get_debug_type($result),
            ));
        }
    }

    /** @internal */
    public function isBadgeLazyLoaded(): bool
    {
        return (bool) $this->evaluate($this->isBadgeLazyLoaded);
    }

    /**
     * What only a table's tab does, refused on a layout tab, where it would do nothing.
     *
     * @internal
     */
    public function assertIsLayoutTab(): void
    {
        $method = match (true) {
            $this->modifyQueryUsing !== null => 'query()',
            $this->excludeQueryWhenResolvingRecord !== false => 'excludeQueryWhenResolvingRecord()',
            default => null,
        };

        if ($method !== null) {
            throw new LogicException(sprintf('The tab "%s" calls %s inside a Tabs layout, which has no query to narrow: only a table\'s tabs() reads it. Hand the tab to a table, or drop %s.', $this->labelText(), $method, $method));
        }
    }

    /**
     * A table's tab as its strip draws it: label, icon and position, and the badge, whose closures
     * receive `query` (the table's scoped query narrowed by this tab). A lazy badge stays off
     * unless asked for; its place is marked instead.
     *
     * @internal
     *
     * @param  Builder<covariant Model>|null  $query
     * @return array<string, mixed>
     */
    public function tableTabProps(string $tableId, ?Builder $query, bool $withLazyBadge = false): array
    {
        if ($this->componentChildren() !== []) {
            throw new LogicException(sprintf('The tab "%s" of the table "%s" has a schema(): a table\'s tab narrows the rows and draws no panel, so the schema would never show.', $this->labelText(), $tableId));
        }

        $props = array_intersect_key(parent::resolveProps(), array_flip(['label', 'icon', 'iconPosition']));

        if ($this->isBadgeLazyLoaded() && ! $withLazyBadge) {
            return $this->badge === [] ? $props : [...$props, 'badgeLazy' => true];
        }

        $badge = $this->resolvedBadge($query);

        return $badge === null ? $props : [...$props, 'badge' => $badge];
    }

    /**
     * One prop rather than three, so a colour or icon never appears without its badge.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = $this->withInheritedColumns(parent::resolveProps());

        if ($this->isBadgeWithheld) {
            return [...$props, 'badgeWithheld' => true];
        }

        $badge = $this->resolvedBadge(null);

        if ($badge !== null) {
            $props['badge'] = $badge;
        }

        return $props;
    }

    /** @param  Builder<covariant Model>|null  $query */
    private function resolvedBadge(?Builder $query): ?object
    {
        $label = $this->evaluate($this->badge['label'] ?? null, ['query' => $query]);

        if ($label === null || $label === '') {
            return null;
        }

        $label = is_float($label) || is_int($label) ? (string) $label : $label;

        // The colour and icon closures also receive the badge, as v5's getBadgeColor($badge).
        /** @var array<string, mixed> $badge */
        $badge = ['label' => $label, ...array_map(fn (mixed $value): mixed => $this->evaluate($value, ['query' => $query, 'badge' => $label]), array_diff_key($this->badge, ['label' => true]))];

        if (in_array($badge['color'] ?? null, ['primary', null], true)) {
            unset($badge['color']);
        }

        if (array_key_exists('iconPosition', $badge)) {
            $position = $badge['iconPosition'] instanceof IconPosition ? $badge['iconPosition']->value : $badge['iconPosition'];

            if (! in_array($position, [null, 'before', 'after'], true)) {
                throw new InvalidArgumentException(sprintf('A tab badge icon position must be "before" or "after", not "%s".', is_scalar($position) ? $position : get_debug_type($position)));
            }

            $badge['iconPosition'] = $position;

            if ($position !== 'after') {
                unset($badge['iconPosition']);
            }
        }

        return (object) $badge;
    }

    private function labelText(): string
    {
        $label = $this->propValue('label');

        return is_string($label) ? $label : '';
    }

    #[\Override]
    protected function type(): string
    {
        return 'tab';
    }

    private function setBadge(string $key, mixed $value): static
    {
        $this->badge[$key] = $value;

        return $this;
    }
}
