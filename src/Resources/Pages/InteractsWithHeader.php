<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Pages\Concerns\InteractsWithHeader as InteractsWithPageHeader;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;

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

    #[\Override]
    protected function cluster(): ?string
    {
        return $this->resource($this->request())::getCluster();
    }

    /**
     * A record page draws the resource's record sub navigation around its content, where the page
     * or else the resource places it (v5's `getRecordSubNavigation()` and `$subNavigationPosition`).
     *
     * @param  array<Component>  $content
     * @return array<Component>
     */
    protected function withSubNavigation(array $content): array
    {
        $resource = $this->resource($this->request());

        // v5 draws the cluster's sub navigation on the list page only: a record page keeps its own, and a create page has none.
        $items = match (true) {
            $this instanceof ListRecords => $this->subNavigationItems(),
            $this instanceof EditRecord, $this instanceof ViewRecord, $this instanceof ManageRelatedRecords => $resource::getRecordSubNavigation($this),
            default => [],
        };

        if ($items === []) {
            return $content;
        }

        return [$this->subNavigationNode($items, static::$subNavigationPosition ?? $resource::getSubNavigationPosition(), $content)];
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
