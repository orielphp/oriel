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

### Hidden columns are still searched

Oriel searches every column you declared `searchable()`, whether or not the reader currently has it visible. Filament consults only visible columns, and this is a deliberate divergence rather than an oversight: matching it would mean sending the reader's hidden-column set along with every search request, and column visibility is a personal chrome preference that is deliberately kept out of the URL and off the wire (see [the column manager](06-column-manager.md)).

The consequence is worth knowing rather than discovering: a row can match on a column the reader has hidden, so a result may appear with no visible reason for matching.

## How the search reaches the query

The search is a partial, case insensitive match: the term matches anywhere inside a searchable column's value, so `ada` finds `Ada Lovelace`. When several columns are searchable the term matches any one of them. A column that is not searchable is never consulted, so a search can only ever reach the columns you offered.

The term travels in a `search` query parameter, so `?search=ada` reproduces the searched view, and the box is seeded from it on a direct visit. Typing is debounced before it navigates, so the table reloads once you pause rather than on every keystroke. Any change to the search returns the table to the first page, so a search that narrows the list below the current page never strands you on an empty page.

When a search matches nothing the table shows a distinct no results state, separate from the empty state a table with no records shows, with a reset that clears the search and brings every row back.

### The search stays inside your query (a scoping guarantee)

A table's `query()` is often the security boundary: a reader's own notifications, one tenant's records, a relation manager's children. Oriel guarantees that an active search cannot widen it.

The search matches any one of several columns, which in SQL is a set of `OR` conditions, and a set of `OR` conditions appended to a constrained query would escape it: `tenant_id = 1 OR name LIKE '%ada%'` returns every matching row in the table. Oriel wraps the whole set in its own group first, so what reaches the database is:

```sql
select * from "projects" where "tenant_id" = 1 and ("name" like '%ada%' or "code" like '%ada%')
```

The constraint you wrote holds, and the search narrows inside it. The same holds for filters, which apply single conditions, and for the query a "select all matching" bulk action re-resolves, because rendering and resolution run the same appliers. This is tested from both directions, including on a scoped query with rows outside the scope that match the term.

One case is yours rather than Oriel's: a custom `Filter::query()` closure receives the real builder, so if your closure adds its own `OR` set, group it yourself.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Filters\Filter;

Filter::make('flagged')
    ->label('Flagged or overdue')
    // Grouped, so the OR cannot escape whatever the table's query() constrained.
    ->query(fn (Builder $query) => $query->where(
        fn (Builder $inner) => $inner->where('flagged', true)->orWhere('due_at', '<', now()),
    ))
```

Oriel deliberately does not wrap that closure for you. Laravel hands a closure passed to `where()` a fresh builder and lifts only its `where` conditions back out, so wrapping would silently drop an `orderBy`, a `join`, or a `select` your closure applies.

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

A single select filter is strict equality on a real column: it keeps the rows whose column equals the chosen value. The other filter shapes widen what a filter can say, each on the same guarded path: `multiple()` matches any of several values, a ternary maps its three states onto a boolean or nullable column, and the base filter runs your own query closure.

Two guards protect the query, and both live in the serializer. A `filter[key]=value` parameter is honored only when the key names a filter you declared, so an unknown key is ignored rather than applied. The value is honored only when it passes that filter's own vocabulary: an option you offered for a select, a member by member check for a multiple select (unknown members drop while the valid rest applies), `1` or `0` for a ternary, and only `1` for a base filter. Either way an out of vocabulary value is simply not applied, rather than raising an error, which mirrors how an unlisted sort falls back rather than throwing.

A filter travels in the spatie bracket parameter, so `?filter[role]=admin` reproduces the filtered view, and applying or clearing a filter returns the table to the first page. The filter button shows how many filters are active, and the reset in its panel clears every filter and the search at once, which is also what the no results state offers when a search or a filter leaves the table empty.

## Filtering with several values at once

`multiple()` lets the reader pick more than one option, and the table keeps the rows matching any of them. The values travel comma joined in the one parameter, so `?filter[role]=admin,member` reproduces the view.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('role')
    ->options([
        'admin' => 'Admin',
        'member' => 'Member',
    ])
    ->multiple()
```

The panel shows a checkbox per option instead of a select, and each chosen value gets its own chip, so removing one value narrows the filter to the rest rather than clearing it. Because the comma separates values on the URL, an option value itself cannot contain a comma when `multiple()` is on, and the table tells you so when you register one.

A hand edited URL keeps the same guarantee the single select has: a value you never declared is dropped from the list while the valid remainder still applies, and a list with nothing valid left is treated as no filter at all.

## True, false, or either

A `TernaryFilter` offers three states: true, false, and a blank state that means either. It suits a boolean column, and with `nullable()` a column whose truth is whether a value is present at all.

```php
use Oriel\Oriel\Schema\Filters\TernaryFilter;

TernaryFilter::make('verified')
    ->label('Verified')
    ->attribute('email_verified_at')
    ->nullable()
    ->trueLabel('Verified users')
    ->falseLabel('Not verified users')
    ->placeholder('All users')
```

Without `nullable()` the filter compares the column itself: true keeps the rows where the column is true and false the rows where it is false. With `nullable()` true keeps the rows where the column is not null and false the rows where it is null, which is what the verified example above wants, since a verified user is one whose `email_verified_at` carries a timestamp.

The three labels have sensible defaults (Yes, No, and Any, all localized), so you set them only when the column reads better with its own words. On the URL the filter is `?filter[verified]=1` for true, `?filter[verified]=0` for false, and absent for the blank state, and any other value is ignored.

When the two column mappings are not what the filter means, `queries()` replaces them with your own, one closure per state. The blank closure is optional and runs when the filter is unset, so leave it out unless the blank state should itself narrow the query.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Filters\TernaryFilter;

TernaryFilter::make('trial')
    ->label('Trial period')
    ->queries(
        true: fn (Builder $query) => $query->whereNotNull('trial_ends_at'),
        false: fn (Builder $query) => $query->whereNull('trial_ends_at'),
        blank: fn (Builder $query) => $query,
    )
```

## Filtering with your own query

When a filter is a yes or no question that no column comparison expresses, the base `Filter` takes an arbitrary query closure. The panel shows it as a checkbox, or a switch with `toggle()`, and ticking it applies your closure.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Filters\Filter;

Filter::make('recent')
    ->label('Recent signups')
    ->query(fn (Builder $query) => $query->where('created_at', '>=', now()->subDays(30)))
    ->toggle()
```

The closure is required, and it receives the query builder as `$query` plus the filter's state as `$data` (with `$state` as an alias), so a Filament closure ports verbatim. It runs only when the filter is active, and on the URL only `?filter[recent]=1` activates it.

The closure never travels to the browser. The wire carries only the filter's name, label, and shape, and the closure runs on the server each time your application rebuilds the table for a request, which happens at render and again when a bulk action re-resolves its matching set. That is why a "select all matching" bulk action respects a custom filter with no extra work: both paths run the same table definition, so they cannot disagree about what matches.

## Filtering by a relationship

`relationship()` points a select filter at a related model instead of a fixed options array: the options are the related records, labelled by the attribute you name, and choosing one keeps the rows related to it.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('team')->relationship('team', 'name')
```

The first argument is the Eloquent relationship on the table's model and the second is the related column shown as the option label. The options load when the table serializes, so the whole related set becomes the select, which fits a modest set like teams or categories.

An optional third closure adjusts the related query, for both the options and the filtering itself.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('team')->relationship('team', 'name', fn (Builder $query) => $query->where('active', true))
```

A relationship filter needs the table's `query()` data source, since the options and the match both come from real models, and it combines with `multiple()` for a "any of these teams" filter.

## Searching a filter's options

`searchable()` turns the filter's control in the panel into a combobox: a small search box above the option list, narrowing the options as the reader types. The declared or relationship loaded options filter in the browser with no server traffic, which suits a list long enough to scan but short enough to serialize.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('team')->relationship('team', 'name')->searchable()
```

For a set too large to serialize at all, give the filter an endpoint with `optionsUrl()`, the same async options contract the [select field](../05-forms/04-select.md) uses: the browser issues a read-only GET to the URL with a `search` query parameter once the reader has typed at least one character, and the response is a JSON array of `{value, label}` pairs. An async filter's declared options are incomplete by design, so its applied values skip the usual declared options check and apply as bound query parameters. For a relationship filter that stays safe by construction (an unknown key simply matches nothing), and for a column filter the binding keeps the query safe while the match decides the rest. The endpoint is your route to authorize, exactly as on the form side.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('team')
    ->relationship('team', 'name')
    ->searchable()
    ->optionsUrl('/team-filter-options')
```

## Starting with a filter applied

`default()` gives a filter a starting value that applies whenever the URL carries no verdict for it. A select takes an option value (or a list of them with `multiple()`), and the base filter and the ternary take a boolean.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('role')
    ->options(['admin' => 'Admin', 'member' => 'Member'])
    ->default('member')
```

A defaulted filter renders as applied, chip and all, and the reader can still clear it. Clearing writes the parameter as present but empty (`?filter[role]=`), which is how a shared URL says "cleared on purpose" rather than "never touched, apply the default". A default that is not one of the declared options is dropped rather than applied, the same whitelist every request value passes.

## Applying filters

Filter changes buffer in the panel and apply together when the reader clicks Apply, as one navigation. This is the default because every filter change is a full request in Oriel, so composing a role, a verification state, and a team into one Apply costs one reload where applying each change live would cost one per click.

Chips are the exception, deliberately: removing a chip, clearing them all, and the no results reset each express one complete intent, so they apply immediately without an Apply step.

A table can opt back into live application, where each change navigates as soon as it is made and the panel shows no Apply button.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('users')
    ->query(User::query())
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->filters([
        SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member']),
    ])
    ->deferFilters(false)
```

## Seeing and removing active filters

The toolbar keeps the search box on the left and gathers the filter controls into a group on the right. That group is where column and bulk controls will join the filter button later, so the layout already reserves their place.

When a filter is active the table shows a row of chips just below the toolbar, reading as the filter label followed by the option you chose, for example Role: Admin. A multiple select shows one chip per chosen value, whose remove narrows the filter to the remaining values, a ternary chip shows its true or false label, and a base filter's chip is its label alone. Each chip carries a remove control, and the row offers a clear all that removes every filter at once. Chip removal applies immediately even while the panel defers, because removing one filter is a complete intent of its own. The search term is not a chip. It stays in the search box, which is its own place to change or clear it, so clearing the chips leaves a running search untouched. Removing one chip or clearing them all returns the table to the first page, the rule every narrowing change follows.

The chips are for seeing and removing filters, not for setting them. You still choose a filter in the panel behind the filter button, and the panel's reset clears the search and every filter together, which is also what the no results state offers when nothing matches.

## Keeping a selection when the query changes

Changing the search term or a filter clears the row selection, in both the explicit and the select-all-matching modes. That is the default because the alternative quietly lies: a tracking-mode selection is "everything matching, minus the rows I unticked", and once the query changes it describes a set the reader never looked at.

Where that is the behaviour you want, opt out:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->columns([TextColumn::make('name')])
    ->records([['_key' => '1', 'name' => 'Ada Lovelace']])
    ->selectable()
    ->deselectAllRecordsWhenFiltered(false);
```

The selection then survives a search or filter change, mode and untick list included, and a select-all-matching action submitted afterwards resolves against the new query minus those unticks, because the server re-resolves the matching set from the query string that rides along at submit time.

The call needs a selection to preserve, so declaring it on a table with neither `selectable()` nor a bulk action throws rather than doing nothing.

Design rationale: [ADR-0030 Filters breadth](../adr/0030-filters-breadth.md), [ADR-0012 Table interaction v2](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0011 Tables](../adr/0011-tables.md).

Related pages: [Columns](02-columns.md), [Tables getting started](01-getting-started.md).
