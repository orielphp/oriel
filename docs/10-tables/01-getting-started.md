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

### Ordering more than one column

`defaultSort()` also takes a map of column to direction, for an order that needs a tiebreaker. It is a map rather than a list because a column cannot be ordered twice.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('notifications')
    ->columns([
        TextColumn::make('read_at')->label('Read')->sortable(),
        TextColumn::make('created_at')->label('Received')->sortable(),
    ])
    ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])
    ->records([
        ['read_at' => null, 'created_at' => '2026-07-26 09:00:00'],
    ])
```

That reads as "unread first, newest unread first": `read_at` is null for an unread row, and null sorts lowest ascending, so the unread rows lead.

A tiebreaker only breaks a tie, which is worth being precise about. Every unread row ties on `read_at`, so `created_at` orders that whole group. The read rows have distinct `read_at` values, so the primary orders them by when they were read and `created_at` never applies to them. If you want one order across every row, sort by that column alone.

When the reader clicks a header, the clicked column takes the primary slot and every declared pair it did not name stays behind it as a tiebreaker. So sorting the table above by `read_at` descending still lists the newest row first inside each group. A tiebreaker is a property of the table, not of the reader: it has no header control and never appears in the URL, so the `sort` parameter still carries one column.

### What a base query's own order means

A table's `query()` may already carry an `ORDER BY`, from a scope, from a relation, or from a plain `orderBy()` call. Laravel's `notifications()` relation applies `->latest()`, for instance.

The rule is that the table owns the ordering whenever it has one to state:

- If the table resolves a sort, whether from `defaultSort()` or from a reader clicking a header, it **replaces** the base query's ordering.
- If the table resolves no sort at all, no `defaultSort()` and no request sort naming a `sortable()` column, the base query's ordering is left exactly as it is.

So you can hand Oriel any ordered relation or scope. Declare a sort and the table's order wins; declare none and the query's own order shows through.

```php
use App\Models\Notification;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('notifications')
    // Handed over with its own ->latest() intact: no reorder() needed.
    ->query(Notification::query()->latest())
    ->columns([
        TextColumn::make('read_at')->label('Read')->sortable(),
        TextColumn::make('created_at')->label('Received')->sortable(),
    ])
    ->defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])
```

If you want a base order to act as a tiebreaker under the reader's sort, state it as one: `defaultSort(['read_at' => 'asc', 'created_at' => 'desc'])` says the same thing as a base `->latest()`, in a place the table can compose with.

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

## Naming the table

A table can carry a heading, a description, and a row of actions above everything else it draws. Together they are the header region, and they render in that order: the heading, the description beneath it, then the header actions beside them (or under them at a narrow width). The toolbar, which holds the search box, the filter trigger, the column manager, and the toolbar actions, sits below the whole region, and the rows below that.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->heading('Workspace members')
    ->description('Everyone who can sign in, with their role and status.')
    ->headerActions([
        Action::make('Invite member')->url('/members/invite'),
    ])
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->records([])
```

The heading and description accept a closure, resolved when the table serializes. Both are omitted from the wire entirely when unset, so a table that names nothing renders no region at all.

The region is chrome rather than part of the row model, so it survives everywhere the rows change shape: it renders on a table with no rows, above the empty state, and it renders in [columns layout](08-layout-columns.md) mode, where there is no table element at all.

### Which action slot to use

There are two, and they are not interchangeable.

`headerActions()` holds actions that read as the heading's own controls. They act on the table as a whole, they are always visible, and Create or Invite is the usual example.

`toolbarActions()` holds everything that belongs with the search box and the filter trigger, and it is where a bulk action goes. That is the rule rather than a convention: a bulk action is revealed by a selection and hidden without one, and the header region is chrome that never appears or disappears, so a bulk action in `headerActions()` is refused when the table is built. The message names the alternative.

If a header action needs the selection, make it a plain action that asks for one:

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Archive selected')
    ->action(route('members.archive'))
    ->accessSelectedRecords()
```

That action stays mounted at all times and is merely disabled while nothing is selected, which is what makes it safe in a region that never hides. See [Selecting without a bulk action](05-bulk-actions.md#selecting-without-a-bulk-action).

Filament permits a bulk action in its own `headerActions()`. Oriel does not, and the divergence is recorded in ADR-0044.

### Where the actions sit

By default the header actions float to the trailing edge, beside the heading, once the viewport is wide enough, and stack beneath it below that. `headerActionsPosition()` keeps them beneath the heading at every width:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\HeaderActionsPosition;

Table::make('members')
    ->headerActions([Action::make('Invite member')->url('/members/invite')], HeaderActionsPosition::Bottom)
```

The same enum can be passed to `headerActionsPosition()` on its own. The two cases and their behaviour mirror Filament's own.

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
