# Searching and filtering

A searchable table shows a search box above its rows. As the reader types, the table narrows to the rows that match, and the search term travels in the URL, so a searched view is a link you can share. You choose which columns the search looks in by marking them searchable.

## Making a column searchable

`searchable()` marks a column as part of the table's global search. The search box appears as soon as at least one column is searchable, with no separate switch to turn it on, and the search matches only the columns you mark.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('name')
    ->label('Name')
    ->searchable()
```

A column you leave unmarked is never searched, even by a hand edited URL, so `searchable()` is both the affordance and the search whitelist in the same way `sortable()` is for sorting.

Marking name and email searchable on a users table gives the reader one box that matches either.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->query(User::query())
    ->columns([
        TextColumn::make('name')->label('Name')->searchable(),
        TextColumn::make('email')->label('Email')->searchable(),
        TextColumn::make('created_at')->label('Registered')->dateTime(),
    ])
```

## How the search reaches the query

The search is a partial, case insensitive match: the term matches anywhere inside a searchable column's value, so `ada` finds `Ada Lovelace`. When several columns are searchable the term matches any one of them. A column that is not searchable is never consulted, so a search can only ever reach the columns you offered.

The term travels in a `search` query parameter, so `?search=ada` reproduces the searched view, and the box is seeded from it on a direct visit. Typing is debounced before it navigates, so the table reloads once you pause rather than on every keystroke. Any change to the search returns the table to the first page, so a search that narrows the list below the current page never strands you on an empty page.

When a search matches nothing the table shows a distinct no results state, separate from the empty state a table with no records shows, with a reset that clears the search and brings every row back.

Design rationale: [ADR-0012 Table interaction v2](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0011 Tables](../adr/0011-tables.md).

Related pages: [Columns](02-columns.md), [Tables getting started](01-getting-started.md).
