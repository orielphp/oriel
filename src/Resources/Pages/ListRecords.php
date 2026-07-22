<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Heading;

/**
 * ADR-0029 R5: the resource list page. The resource's table() is served
 * as-is, with two suppressible defaults applied around it: rows link to the
 * edit page when the author never called recordUrl() (the v5 framework
 * behavior with View removed from its precedence), and a "New {label}"
 * Create action is appended when the table declares no toolbar actions at
 * all (our sugar, since Filament places its CreateAction by scaffolding).
 * The auto record URL applies to the Eloquent query() path; a table built on
 * the array records() path sets its own.
 */
class ListRecords extends Page
{
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $table = $resource::getTable();

        // Only when the resource declares an edit page (ADR-0029 amendment):
        // without one there is nothing to auto-link, and the closure would
        // throw per row at serialization for a table with no explicit
        // recordUrl.
        if ($resource::hasPage('edit')) {
            $table->defaultRecordUrl(
                static fn (Model $record): string => $resource::getUrl('edit', ['record' => $record]),
            );
        }

        // Only when the resource declares a create page (ADR-0029 amendment):
        // an index-only resource has nothing to link, and building the action
        // eagerly would throw inside getUrl('create') before the was-called
        // deferral could even apply.
        if ($resource::hasPage('create')) {
            $table->defaultToolbarActions([
                Action::make((string) trans('oriel::resources.create', ['label' => $resource::getModelLabel()]))
                    ->url($resource::getUrl('create')),
            ]);
        }

        return [
            Heading::make($this->getTitle())->level(1),
            $table,
        ];
    }

    public function getTitle(): string
    {
        return static::$title ?? Str::headline($this->resource($this->request())::getPluralModelLabel());
    }
}
