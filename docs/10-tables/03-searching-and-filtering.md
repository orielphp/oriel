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

## Adding a select filter

A filter narrows the table to the rows that match a value you choose. A `SelectFilter` offers a fixed set of options and keeps the rows whose column equals the one you pick. You add filters with `filters()`, and a filter button appears above the table with a count of how many are active.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('role')
    ->options([
        'admin' => 'Admin',
        'member' => 'Member',
    ])
```

The argument to `make()` names the filter, and by default it is also the column the filter matches. The `options()` array maps each stored value to the label the reader sees, so the keys are what the column is compared against and the values are what the select shows. The label above the select is the humanized filter name unless you set `label()`.

You register filters on the table alongside its columns.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('users')
    ->query(User::query())
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role'),
    ])
    ->filters([
        SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
    ])
```

## Filtering a different column

By default a filter matches the column that shares its name. `attribute()` points the filter at a different column, for when the filter name and the column differ.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('role')
    ->attribute('role_key')
    ->options(['admin' => 'Admin', 'member' => 'Member'])
```

## How a filter reaches the query

A select filter is strict equality on a real column: it keeps the rows whose column equals the chosen value, and nothing more. It is closure free, so a filter expresses only that equality.

Two guards protect the query, and both live in the serializer. A `filter[key]=value` parameter is honored only when the key names a filter you declared, so an unknown key is ignored rather than applied. The value is honored only when it is one of the options you offered, so a value you never listed is ignored as well. Either way the filter is simply not applied, rather than raising an error, which mirrors how an unlisted sort falls back rather than throwing.

A filter travels in the spatie bracket parameter, so `?filter[role]=admin` reproduces the filtered view, and applying or clearing a filter returns the table to the first page. The filter button shows how many filters are active, and the reset in its panel clears every filter and the search at once, which is also what the no results state offers when a search or a filter leaves the table empty.

## Seeing and removing active filters

The toolbar keeps the search box on the left and gathers the filter controls into a group on the right. That group is where column and bulk controls will join the filter button later, so the layout already reserves their place.

When a filter is active the table shows a row of chips just below the toolbar, one chip per active filter, reading as the filter label followed by the option you chose, for example Role: Admin. Each chip carries a remove control that clears only that filter, and the row offers a clear all that removes every filter at once. The search term is not a chip. It stays in the search box, which is its own place to change or clear it, so clearing the chips leaves a running search untouched. Removing one chip or clearing them all returns the table to the first page, the rule every narrowing change follows.

The chips are for seeing and removing filters, not for setting them. You still choose a filter in the panel behind the filter button, and the panel's reset clears the search and every filter together, which is also what the no results state offers when nothing matches.

Design rationale: [ADR-0012 Table interaction v2](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0011 Tables](../adr/0011-tables.md).

Related pages: [Columns](02-columns.md), [Tables getting started](01-getting-started.md).
