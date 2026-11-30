<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

/**
 * v5's ManageRecords (`filament/src/Resources/Pages/ManageRecords.php`): the list page of a simple
 * resource, one with no create, edit or view page, whose CreateAction, EditAction and ViewAction
 * draw the resource's form() and infolist() as modals (`ListRecords`). Without the resource's
 * breadcrumbs, as v5's `hasResourceBreadcrumbs()` answers false: only its own `$breadcrumb`.
 */
class ManageRecords extends ListRecords
{
    /** @return array<int|string, string> */
    #[\Override]
    public function getBreadcrumbs(): array
    {
        $breadcrumb = static::$breadcrumb;

        return $breadcrumb === null ? [] : [$breadcrumb];
    }
}
