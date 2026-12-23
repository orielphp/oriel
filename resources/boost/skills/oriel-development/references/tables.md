# Tables

`Oriel\Oriel\Schema\Components\Table` takes an id in `make()`. Give it `query()` for Eloquent or `records()` for an array.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('projects')
    ->query(Project::query())
    ->columns([
        TextColumn::make('name')->searchable()->sortable(),
        TextColumn::make('status')->badge(),
    ])
    ->filters([
        SelectFilter::make('status')->options(['planned' => 'Planned']),
    ])
    ->recordActions([EditAction::make(), DeleteAction::make()])
    ->toolbarActions([DeleteBulkAction::make()]);
```

- Actions go in `recordActions()`, `toolbarActions()`, `headerActions()` and `emptyStateActions()`. A bulk action goes in `toolbarActions()`.
- Column classes: `TextColumn`, `IconColumn`, `ImageColumn`, `ColorColumn`, `SelectColumn`, `ToggleColumn`, `TextInputColumn`, `CheckboxColumn`, `CustomColumn` and `ColumnGroup`.
- A row carries only the declared columns, so declare a column for every value the client needs.
- Search, filters, sort and page live in the address. Two tables on one page need different ids.
- A `records()` table draws no search or filter control.

Docs: https://oriel.mintlify.site/tables/overview
