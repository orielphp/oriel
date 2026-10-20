<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Pages\Concerns\InteractsWithHeader as InteractsWithPageHeader;

/**
 * The page header of the four generic resource pages: any page's header hooks, plus v5's
 * `$heading` and `$subheading` properties and the nested resource's parent beneath the heading.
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
     * parent the route names, since Oriel draws no breadcrumb to say whose records these are.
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
}
