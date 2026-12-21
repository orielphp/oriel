<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader as InteractsWithPageHeader;
use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Region;
use Oriel\Oriel\Schema\Components\SubNavigation;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Support\PanelsRenderHook;

/**
 * The page header of the four generic resource pages: any page's header hooks, plus `$heading`
 * and `$subheading` properties, the nested resource's parent beneath the heading, and v5's
 * breadcrumb trail.
 */
trait InteractsWithHeader
{
    use InteractsWithPageHeader;

    protected ?string $heading = null;

    protected ?string $subheading = null;

    public function getHeading(): string
    {
        return $this->heading ?? $this->getTitle();
    }

    /**
     * A nested resource's pages name their parent beneath the heading, the record title of the
     * parent the route names, for a host whose own chrome draws no breadcrumb trail.
     */
    public function getSubheading(): ?string
    {
        if ($this->subheading !== null) {
            return $this->subheading;
        }

        $resource = $this->resource($this->request());
        $parent = $resource::getParentRecord();

        return $parent === null ? null : $resource::getParentResource()::getRecordTitle($parent);
    }

    /**
     * v5's trail: the parent chain outermost first, the resource, the record on edit and view, then
     * the page itself.
     *
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        $resource = $this->resource($this->request());
        $record = $this instanceof EditRecord || $this instanceof ViewRecord || $this instanceof ManageRelatedRecords ? $this->getRecord() : null;

        return [
            ...self::ancestorBreadcrumbs($resource),
            $resource::routeUrl('index') => $resource::getBreadcrumb(),
            // v5 leaves the page's own record out when the resource has no record title.
            ...($record !== null && $resource::hasRecordTitle() ? self::recordBreadcrumb($resource, $record, $resource::getRecordTitle($record)) : []),
            $this->getBreadcrumb(),
        ];
    }

    /**
     * A record page draws the resource's record sub navigation around its content, where the
     * resource places it (v5's `getRecordSubNavigation()` and `$subNavigationPosition`).
     *
     * @param  array<Component>  $content
     * @return array<Component>
     */
    protected function withSubNavigation(array $content): array
    {
        if (! $this instanceof EditRecord && ! $this instanceof ViewRecord && ! $this instanceof ManageRelatedRecords) {
            return $content;
        }

        $resource = $this->resource($this->request());
        $items = $resource::getRecordSubNavigation($this);

        if ($items === []) {
            return $content;
        }

        $position = $resource::getSubNavigationPosition();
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

        return [$node];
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

    /** The page's `$breadcrumb`, else v5's "List", "Create", "Edit" or "View". */
    #[\Override]
    public function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? $this->chrome('resources.breadcrumb_'.match (true) {
            $this instanceof ListRecords => 'list',
            $this instanceof CreateRecord => 'create',
            $this instanceof EditRecord => 'edit',
            default => 'view',
        });
    }

    /**
     * @param  class-string<resource>  $resource
     * @return array<int|string, string>
     */
    private static function ancestorBreadcrumbs(string $resource): array
    {
        $parent = $resource::isNested() ? $resource::getParentRecord() : null;

        if ($parent === null) {
            return [];
        }

        $parentResource = $resource::getParentResource();

        return [
            ...self::ancestorBreadcrumbs($parentResource),
            $parentResource::routeUrl('index') => $parentResource::getBreadcrumb(),
            ...self::recordBreadcrumb($parentResource, $parent, $parentResource::hasRecordTitle() ? $parentResource::getRecordTitle($parent) : $parentResource::getTitleCaseModelLabel()),
        ];
    }

    /**
     * Linked to the view page when the reader may view the record, else to the edit page when they
     * may update it, else drawn without a link, as v5 does.
     *
     * @param  class-string<resource>  $resource
     * @return array<int|string, string>
     */
    private static function recordBreadcrumb(string $resource, Model $record, string $title): array
    {
        $url = $resource::getRecordPageUrl($record);

        return $url === null ? [$title] : [$url => $title];
    }
}
