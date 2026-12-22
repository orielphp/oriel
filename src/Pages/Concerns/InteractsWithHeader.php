<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages\Concerns;

use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\FilterAction;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\SubNavigation;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Support\DeferredRegion;
use Oriel\Oriel\Support\PanelsRenderHook;

/**
 * The page header and its two widget bands, under v5's names, for any Page that opts in by
 * returning `withHeader($body)` from content(), as the resource pages do.
 *
 * The header row is v5's: heading and subheading as one group with the actions beside them,
 * stacked below `sm`. It degrades to what it holds, so a page with no actions and no subheading
 * emits a bare Heading.
 *
 * Hooks rather than `$heading` and `$subheading` properties: a class cannot redeclare a property
 * its own trait declares with another default.
 */
trait InteractsWithHeader
{
    public function getHeading(): string
    {
        return $this->getTitle();
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * The header actions this request's page draws, for a write route that also serves them to ask
     * whether one draws for the record (ADR-0163).
     *
     * @internal
     *
     * @return array<Action|ActionGroup>
     */
    public function headerActionsFor(Request $request): array
    {
        $this->bindRequest($request);

        return $this->withPageRecord($this->getHeaderActions());
    }

    /** The header draws only what authorize() lets through, so an action it refuses is no longer in the call tree: its call answers 403 here, a hidden() one 404. */
    #[\Override]
    protected function refusesUndrawnCall(string $key, Request $request): bool
    {
        $refused = false;

        foreach ($this->headerActionsFor($request) as $member) {
            $check = static function (Action $action) use ($key, &$refused): void {
                if ($action->hasCallback() && $action->deriveKey() === $key && $action->askAuthorizationApart()->isVisible() && ! $action->isDisabled() && ! $action->isAuthorized()) {
                    $refused = true;
                }
            };

            $member instanceof ActionGroup ? $member->eachAction($check) : $check($member);
        }

        return $refused;
    }

    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        return [];
    }

    /**
     * @return int|array<string, int>
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * @return array<Component>
     */
    protected function getFooterWidgets(): array
    {
        return [];
    }

    /**
     * @return int|array<string, int>
     */
    public function getFooterWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * Header, header widgets, the body, footer widgets, as in v5. A page that wires its header
     * actions into its body (a list page's table answers their export and import routes) passes the
     * instances it wired, so those are the ones drawn.
     *
     * @param  array<Component>  $body
     * @param  array<Action|ActionGroup>|null  $headerActions
     * @return array<Component>
     */
    protected function withHeader(array $body, ?array $headerActions = null): array
    {
        return array_values([
            $this->header($headerActions ?? $this->getHeaderActions()),
            ...$this->withSubNavigation(array_filter([
                ...self::visibleOnly($this->hooked(PanelsRenderHook::PageHeaderWidgetsBefore)),
                $this->widgets('header', $this->getHeaderWidgetsColumns(), PanelsRenderHook::PageHeaderWidgetsStart, PanelsRenderHook::PageHeaderWidgetsEnd),
                ...self::visibleOnly($this->hooked(PanelsRenderHook::PageHeaderWidgetsAfter)),
                ...$body,
                ...self::visibleOnly($this->hooked(PanelsRenderHook::PageFooterWidgetsBefore)),
                $this->widgets('footer', $this->getFooterWidgetsColumns(), PanelsRenderHook::PageFooterWidgetsStart, PanelsRenderHook::PageFooterWidgetsEnd),
                ...self::visibleOnly($this->hooked(PanelsRenderHook::PageFooterWidgetsAfter)),
            ])),
        ]);
    }

    /**
     * @param  array<Component>  $content
     * @return array<Component>
     */
    protected function withSubNavigation(array $content): array
    {
        $items = $this->subNavigationItems();

        return $items === [] ? $content : [$this->subNavigationNode($items, static::getSubNavigationPosition(), $content)];
    }

    /**
     * The sub navigation around the content, its hook slots filled.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<Component>  $content
     */
    protected function subNavigationNode(array $items, SubNavigationPosition $position, array $content): SubNavigation
    {
        $node = SubNavigation::make($items, $position)->schema($content);

        foreach ($this->subNavigationHooks($position) as $slot => $hook) {
            $nodes = array_values(array_filter($this->hooked($hook), static fn (Component $hooked): bool => $hooked->isVisible()));

            foreach ($nodes as $hooked) {
                if ($hooked instanceof Table || $hooked instanceof Region || $hooked instanceof Form) {
                    throw new InvalidArgumentException(sprintf('A %s cannot go in the sub navigation\'s %s slot: it is a strip of links, and a table, a region or a form is a page body. Put it in the page\'s content.', $hooked::class, $slot));
                }
            }

            if ($nodes !== []) {
                $node->slot($slot, $nodes);
            }
        }

        return $node;
    }

    /**
     * v5's ten sub navigation points, by the slot of the node each fills: the position's own two
     * outside the list, the two around the list (not for the top bar), and the two of the phone menu.
     *
     * @return array<string, PanelsRenderHook>
     */
    private function subNavigationHooks(SubNavigationPosition $position): array
    {
        [$before, $after] = match ($position) {
            SubNavigationPosition::Start => [PanelsRenderHook::PageSubNavigationStartBefore, PanelsRenderHook::PageSubNavigationStartAfter],
            SubNavigationPosition::Top => [PanelsRenderHook::PageSubNavigationTopBefore, PanelsRenderHook::PageSubNavigationTopAfter],
            SubNavigationPosition::End => [PanelsRenderHook::PageSubNavigationEndBefore, PanelsRenderHook::PageSubNavigationEndAfter],
        };

        return [
            'before' => $before,
            'after' => $after,
            ...($position === SubNavigationPosition::Top ? [] : [
                'sidebar-before' => PanelsRenderHook::PageSubNavigationSidebarBefore,
                'sidebar-after' => PanelsRenderHook::PageSubNavigationSidebarAfter,
            ]),
            'mobile-before' => PanelsRenderHook::PageSubNavigationMobileMenuBefore,
            'mobile-after' => PanelsRenderHook::PageSubNavigationMobileMenuAfter,
        ];
    }

    /** @param  array<Action|ActionGroup>  $actions */
    private function header(array $actions): Component
    {
        $heading = Heading::make($this->getHeading())->level(1);
        $subheading = $this->getSubheading();

        $parts = [
            ...self::visibleOnly($this->hooked(PanelsRenderHook::PageHeaderHeadingBefore)),
            $heading,
            ...self::visibleOnly($this->hooked(PanelsRenderHook::PageHeaderHeadingAfter)),
            ...($subheading === null ? [] : [Text::make($subheading)->color('gray')->size('lg')]),
        ];

        $title = count($parts) === 1 ? $heading : Stack::make()->gap(2)->schema($parts);

        $actions = self::visibleOnly($this->withPageRecord($actions));
        $before = $this->hookedActionNodes(PanelsRenderHook::PageHeaderActionsBefore);
        $after = $this->hookedActionNodes(PanelsRenderHook::PageHeaderActionsAfter);

        if ($before === [] && $after === []) {
            // v5's `.fi-ac` row, which wraps; grow(false) keeps it at its own width beside the title from `sm`.
            return $actions === [] ? $title : Flex::make([$title, Actions::make($actions)->grow(false)])->from('sm');
        }

        return Flex::make([$title, Flex::make([...$before, ...($actions === [] ? [] : [Actions::make($actions)]), ...$after])->grow(false)])->from('sm');
    }

    /**
     * The nodes a hook beside the header actions returns, its actions handed the page's record and
     * defaults as the page's own are.
     *
     * @return list<Component>
     */
    private function hookedActionNodes(PanelsRenderHook $hook): array
    {
        $nodes = $this->hooked($hook);

        $this->withPageRecord(array_values(array_filter($nodes, static fn (Component $node): bool => $node instanceof Action || $node instanceof ActionGroup)));

        return self::visibleOnly($nodes);
    }

    /**
     * As in v5, a record page hands its actions the page's record, and every page its default
     * record title and model.
     *
     * @param  array<Action|ActionGroup>  $actions
     * @return array<Action|ActionGroup>
     */
    private function withPageRecord(array $actions): array
    {
        // Asked before the call walk lends them, since visibility is read here.
        foreach ($actions as $action) {
            if ($action instanceof FilterAction) {
                $action->forPage($this);
            }

            if ($action instanceof Action) {
                $action->pageDefaults($this->getDefaultActionRecordTitle(...), $this->getDefaultActionModel(...));
            }
        }

        if (method_exists($this, 'getRecord')) {
            $record = $this->getRecord();

            foreach ($actions as $action) {
                $action->recordUnlessSet($record);
            }
        }

        $link = function (Action $action): void {
            if (! $action->hasUrl() && ! $action->opensModal() && ! $action->hasCallback() && ! $action->postsToRoute() && ($url = $this->getDefaultActionUrl($action)) !== null) {
                $action->url($url);
            }
        };

        foreach ($actions as $action) {
            $action instanceof ActionGroup ? $action->eachAction($link) : $link($action);
        }

        return $actions;
    }

    /**
     * A band's widgets, each lazy one as the placeholder of its own deferred region in its grid
     * place, as v5's CanBeLazy draws every widget once it scrolls into view by default.
     *
     * @param  int|array<string, int>  $columns
     */
    private function widgets(string $band, int|array $columns, PanelsRenderHook $start, PanelsRenderHook $end): ?Grid
    {
        $widgets = $this->bandWidgets($band);

        foreach ($widgets as $index => $widget) {
            if ($widget->isLazyLoaded() && ! $this->redrawsEnvelope()) {
                $widgets[$index] = Region::make(self::widgetRegionName($band, $index, $widget))->spanLike($widget)->placeholderFor($widget)->band('widgets-'.$band);
            }
        }

        $widgets = [...self::visibleOnly($this->hooked($start)), ...$widgets, ...self::visibleOnly($this->hooked($end))];

        return $widgets === [] ? null : Grid::make($columns)->schema($widgets);
    }

    /**
     * One viewport triggered region per lazy widget, a band's sharing one request (the renderer
     * asks for the whole band when it comes into view) as v5's one stats widget is one: each
     * region is rescued on its own, so one widget that throws leaves the rest.
     *
     * @return array<string, DeferredRegion>
     */
    #[\Override]
    protected function widgetRegions(): array
    {
        $regions = [];

        foreach (['header', 'footer'] as $band) {
            foreach ($this->bandWidgets($band) as $index => $widget) {
                if ($widget->isLazyLoaded() && ! $this->redrawsEnvelope()) {
                    $regions[self::widgetRegionName($band, $index, $widget)] = DeferredRegion::make(fn (): array => [$this->bandWidgets($band)[$index]])->whenVisible();
                }
            }
        }

        return $regions;
    }

    /**
     * A lazy table widget without a state identity takes its region's name as one, since a region
     * reloads by name and its table's state must nest under the same name.
     *
     * @return list<Component>
     */
    private function bandWidgets(string $band): array
    {
        return $this->oncePerRequest('widgets-'.$band, function () use ($band): array {
            $widgets = self::visibleOnly($band === 'header' ? $this->getHeaderWidgets() : $this->getFooterWidgets());

            foreach ($widgets as $index => $widget) {
                if (! $widget instanceof Table) {
                    continue;
                }

                $widget->drawnAsWidget();

                if ($widget->isLazyLoaded() && $widget->getQueryStringIdentifier() === null) {
                    $widget->queryStringIdentifier(self::widgetRegionName($band, $index, $widget));
                }
            }

            return $widgets;
        });
    }

    /** A table widget's region is named by its table's state identity, any other by its place. */
    private static function widgetRegionName(string $band, int $index, Component $widget): string
    {
        return $widget instanceof Table ? ($widget->getQueryStringIdentifier() ?? "widgets-{$band}-{$index}") : "widgets-{$band}-{$index}";
    }

    /**
     * A band or an action group decides from what it will draw, as v5 hides a widget band whose
     * filtered list is empty, so a hidden member leaves no empty container or gap.
     *
     * @template T of Component
     *
     * @param  array<T>  $components
     * @return list<T>
     */
    private static function visibleOnly(array $components): array
    {
        return array_values(array_filter($components, static fn (Component $component): bool => $component->isVisible()));
    }
}
