<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\SearchResources;

use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/**
 * A concrete, searchable resource discovery must FIND (ADR-0052 D1).
 */
class DiscoveredGadgetResource extends Resource
{
    protected static ?string $model = \GsGadget::class;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class];
    }
}
