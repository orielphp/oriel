<?php

declare(strict_types=1);

namespace Oriel\Oriel\Tests\Fixtures;

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

/** The table configuration the `nodes/select-modal-table*.json` pickers pick projects from. */
final class FixtureProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table->columns([TextColumn::make('name')->label('Name')->searchable()]);
    }
}
