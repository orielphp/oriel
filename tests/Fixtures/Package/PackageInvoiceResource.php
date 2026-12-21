<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures\Package;

use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Resources\Pages\ViewRecord;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/** A resource a package ships, outside the application's `search.path`. */
class PackageInvoiceResource extends Resource
{
    protected static ?string $model = PackageInvoice::class;

    protected static ?string $slug = 'pkg-invoices';

    public static function getGloballySearchableAttributes(): array
    {
        return ['number'];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([TextColumn::make('number')]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecords::class, 'view' => ViewRecord::class];
    }
}
