# Tables getting started

A table renders a sortable, paginated list of records. You describe its columns in PHP and give it a data source, and the renderer draws the header, the rows, and a pagination bar beneath them. The table's state, meaning its sort column, its page, and its page size, lives in the page URL, so a sorted, paged view is a link you can share.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->query(User::query())
    ->columns([
        TextColumn::make('name')->label('Name')->sortable(),
        TextColumn::make('email')->label('Email'),
        TextColumn::make('created_at')->label('Registered')->dateTime()->sortable(),
    ])
    ->defaultSort('created_at', 'desc')
```

The first argument to `make()` is the table id. It names the table and travels on the wire, and a later release uses it to keep two tables on one page from sharing state.

## Choosing a data source

A table draws its rows from one of two sources. `query()` takes an Eloquent query builder and is the usual choice: the table applies the sort and the pagination to the builder when it serializes, so only the current page of records crosses the wire.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->query(User::query())
    ->columns([
        // your columns
    ])
```

`records()` takes an array of rows already in hand. It serializes them on a single page, which suits a fixed list or a table whose data does not come from the database. Each row is an associative array keyed by your column keys.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role'),
    ])
    ->records([
        ['name' => 'Ada Lovelace', 'role' => 'Owner'],
        ['name' => 'Grace Hopper', 'role' => 'Admin'],
    ])
```

A table takes one source or the other. Setting both `query()` and `records()` throws an `InvalidArgumentException` as you build it.

## Setting the initial order

`defaultSort()` sets the column and direction the table uses before the reader sorts it. The direction is `asc` or `desc`, and it is validated as you build the table.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name')->sortable(),
    ])
    ->defaultSort('name', 'asc')
    ->records([
        ['name' => 'Ada Lovelace'],
    ])
```

Only a column marked `sortable()` can be sorted from its header, but `defaultSort()` may name any declared column.

## Choosing the page sizes

By default the table shows ten rows a page and offers ten, twenty five, and fifty in the per page selector. `defaultPerPage()` sets the starting page size, and `perPageOptions()` sets the choices the selector offers.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->defaultPerPage(25)
    ->perPageOptions([25, 50, 100])
    ->records([
        ['name' => 'Ada Lovelace'],
    ])
```

The pagination bar sits beneath the table. A record summary reads on the leading edge, such as Showing 1 to 10 of 57 results, the per page selector sits in the middle, and a numbered pager with its previous and next controls sits on the trailing edge. The summary and the control labels are chrome Oriel owns and localizes; see [Localization](../12-localization.md).

## Writing the empty state

When the table has no rows it shows an empty state. `emptyStateHeading()` sets its heading, and `emptyStateDescription()` sets the line beneath it.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->emptyStateHeading('No members yet')
    ->emptyStateDescription('Members you add will appear here.')
    ->records([])
```

## How the table state travels

The table's sort, page, and page size live in the URL query string, following the spatie/laravel-query-builder conventions, so `?sort=-created_at&page=2&per_page=25` reads as newest first, second page, twenty five to a page. A minus sign in front of the sort column reverses the order. Because the state is in the URL, a link reproduces the exact view, and your controller may hand the same request to spatie's query builder if you want that package to apply the sort.

Only a column marked `sortable()` may be sorted, and a sort naming any other column is ignored rather than applied, so a hand edited URL can never sort by a column you did not offer. The page and the page size are held within the bounds the table declares.

## Acting on rows

A table can carry actions as well as columns. A row action sits on each row and acts on that one record; see [Row actions](04-row-actions.md). A toolbar action sits above the table: a bulk action acts on the rows a reader selects, and a plain action, such as a create button, is always available. Both are registered with `toolbarActions()`; see [Bulk actions](05-bulk-actions.md).

Design rationale: [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), and [ADR-0002 Wire protocol](../adr/0002-wire-protocol-v1.md).

Related pages: [Columns](02-columns.md), [Row actions](04-row-actions.md), [Bulk actions](05-bulk-actions.md), [Rendering schemas](../03-rendering-schemas.md).
