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

### Giving a column its own search box

`searchable(isIndividual: true)` gives a column an input of its own, in a row under the table head, alongside the global box.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email')
    ->searchable(isIndividual: true)
```

Individual searches NARROW. Each one ANDs with every other and with the global term, while a column's own targets OR within its group, so typing "ada" in the name box and "example" in the email box returns rows that match both. They are live, on the same debounce the global box uses, so a table has one typing rhythm rather than two.

`isGlobal: false` keeps a column out of the global term while leaving it searchable on its own, which is how a reference or an id column stops flooding a plain search without becoming unsearchable.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('reference')
    ->label('Reference')
    ->searchable(isIndividual: true, isGlobal: false)
```

The two affordances have independent gates. The global box appears when at least one column is globally searchable or the table declares an extra target, and the per column row appears when at least one column is individually searchable, so a table whose only searchable column is individual only shows no global box at all.

Each input travels under its own key, `?column_search[email]=ada`, which composes with the sort, the page and any filters already on the URL. Filament keeps its column searches in component state with no URL form at all, so this dialect is Oriel's own rather than an inherited one.

Each input is named for its column, so a screen reader reads "Search Email" rather than the bare "Search" Filament gives every one of them.

The row of inputs sits in the table head. Filament puts it in the body instead, as the first row, which makes a row of chrome indistinguishable from a record: a `tbody tr:first-child` selector starts pointing at the inputs, and anything counting rows counts one holding no data. Keeping it in the head means the first row of the body is still the first record.

### Hidden columns are still searched

Oriel searches every column you declared `searchable()`, whether or not the reader currently has it visible. Filament consults only visible columns, and this is a deliberate divergence rather than an oversight: matching it would mean sending the reader's hidden-column set along with every search request, and column visibility is a personal chrome preference that is deliberately kept out of the URL and off the wire (see [the column manager](06-column-manager.md)).

The consequence is worth knowing rather than discovering: a row can match on a column the reader has hidden, so a result may appear with no visible reason for matching.

Per column search inherits the same divergence, in a sharper form. Hiding a column whose own search term is applied takes the input away while the term keeps narrowing, so the reader loses both the visible reason and the control that set it. Clearing the term before hiding the column is the way out.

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

## Changing the search box's words and timing

`searchPlaceholder()` replaces the words in the search box. The same string names the box for assistive technology, so the two can never say different things.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name')->searchable(),
    ])
    ->searchPlaceholder('Find a member')
```

`searchDebounce()` sets how long the table waits after a keystroke before it searches, in milliseconds. It waits 400 by default. Raise it for an expensive query, lower it for a small table.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name')->searchable(),
    ])
    ->searchDebounce(800)
```

`searchOnBlur()` waits instead until the reader leaves the box, or presses Enter, and then searches once. Use it where even a slow debounce runs the query more often than the query can afford. It replaces the wait rather than adding to it, so a table that searches on blur never searches while you type.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name')->searchable(),
    ])
    ->searchOnBlur()
```

Both levers apply to the per-column search inputs as well as the shared box, so one table searches at one rhythm.

## Searching more than the columns

A column's search normally matches the column's own key. Passing an array or a string searches those attributes instead, which is how one visible column can stand in for several underlying ones.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('name')->searchable(['first_name', 'last_name'])
```

A `query:` closure replaces that column's clause entirely, for a match no `like` expresses.

Some things worth searching have no column at all. `Table::searchable()` takes extra targets: plain attributes, relationship paths, and closures. They join the global term's own group, so a reader searching for a team name finds the rows even though no column shows it.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([TextColumn::make('name')->searchable()])
    ->records([['name' => 'Ada']])
    ->searchable(['team.name'])
```

A dotted target resolves through its whole chain, so `team.name` and `team.owner.name` both work, and so does a column whose own key is a relation path. A to-many hop is welcome here even though sorting refuses one, because a search asks whether any related row matches.

Two divergences from Filament are worth knowing, and both run in Oriel's favour. A dot path that cannot be qualified throws an actionable error naming the target, where Filament compiles it blindly into a JSON path and returns nothing. And every target is resolved on its own terms: Filament decides whether a target is relational by looking at the column's name instead of the target, so `TextColumn::make('title')->searchable(['author.name'])` searches a JSON column called `author` there and searches the relation here.

The one divergence that costs you something: a multi-word term splits on whitespace, where Filament's tokenizer lets a quoted phrase carry a space.

`searchUsing()` replaces the entire global search pass with one closure. It is the escape hatch for a search that no combination of columns and targets expresses, and it is worth saying plainly that it replaces everything: the columns you marked searchable and the extra targets you declared both stop participating.

## Searching for a percent sign

`%` and `_` are wildcards in SQL's `LIKE`, and a reader typing one means the character. Oriel escapes both, along with the escape character itself, and declares the escape on the comparison, so searching for `50% off` finds the rows containing that text and not every row whose name happens to start with "50" and end with "off". The same holds for the search box on a table, a select field, a relation manager's picker, the global search palette, and a query builder text rule: one compiler answers for all of them.

Filament escapes none of these, so a reader who types `%` there matches every row. Escaping without declaring the escape character is worse than not escaping at all on SQLite and any other engine with no default escape, because the term then matches nothing; that is a defect Oriel shipped for one release on the select field and the picker, and it is fixed in every place at once.

## Searching more than one word

A search term with more than one word is split into words, and every word must match something. A term of more than 50 words is refused with a 413, since each word adds clauses to the query. Each word matches across all the searchable columns and targets, so "ada platform" finds the row whose name matches "ada" and whose team matches "platform", which is usually what a reader typing two words means.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([TextColumn::make('name')->searchable()])
    ->records([['name' => 'Ada']])
    ->splitSearchTerms(false)
```

This is a change in behaviour rather than a new control. A two word search used to match only where the whole string appeared in one value, and now it narrows by each word separately, so an existing search can return different rows than it did. `splitSearchTerms(false)` restores whole string matching. One divergence: Oriel splits on whitespace, so Filament's quoted phrase support is not reproduced.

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

Two guards protect the query, and both live in the serializer. A `filter[key][field]=value` parameter is honored only when the key names a filter you declared, so an unknown key is ignored rather than applied. The value is honored only when it passes that filter's own vocabulary: an option you offered for a select, a member by member check for a multiple select (unknown members drop while the valid rest applies), `1` or `0` for a ternary, and only `1` for a base filter. Either way an out of vocabulary value is simply not applied, rather than raising an error, which mirrors how an unlisted sort falls back rather than throwing.

Every filter's state travels FIELD KEYED under its own name, using the same field names Filament uses, so `?filter[role][value]=admin` reproduces the filtered view and applying or clearing a filter returns the table to the first page. The field name depends on the filter type: `isActive` for a base filter, `value` for a ternary or a single select, and `values` for a multiple select.

This is a breaking change. Filters used to travel as a single scalar (`?filter[role]=admin`), and that form is no longer read: the parameter is not an array, so the whitelist drops it and the filter falls back to its default rather than applying something the URL did not quite say. An old bookmark therefore stops filtering instead of filtering wrongly, which is the same direction every other unrecognised parameter takes. The filter button shows how many filters are active, and the reset in its panel clears every filter and the search at once, which is also what the no results state offers when a search or a filter leaves the table empty.

## Filtering with several values at once

`multiple()` lets the reader pick more than one option, and the table keeps the rows matching any of them. The values travel as a real bracketed array under the `values` field, so `?filter[role][values][]=admin&filter[role][values][]=member` reproduces the view.

Those values used to be comma joined in one parameter, which meant an option value could not itself contain a comma and the table refused one at construction. Both the convention and the refusal are gone, so a comma inside an option value is now ordinary.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('role')
    ->options([
        'admin' => 'Admin',
        'member' => 'Member',
    ])
    ->multiple()
```

The panel shows a checkbox per option instead of a select, and the chosen values share one chip, `Role: Admin & Member`, whose removal clears the filter. That is Filament's chip, and since 2026-09-23 it is Oriel's too: each chosen value used to get a chip of its own. Because the comma separates values on the URL, an option value itself cannot contain a comma when `multiple()` is on, and the table tells you so when you register one.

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

The three labels have sensible defaults (Yes, No, and Any, all localized), so you set them only when the column reads better with its own words. On the URL the filter is `?filter[verified][value]=1` for true, `?filter[verified][value]=0` for false, and absent for the blank state, and any other value is ignored.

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

The closure is required, and it receives the query builder as `$query` plus the filter's state as `$data` (with `$state` as an alias), so a Filament closure ports verbatim. It runs only when the filter is active, and on the URL only `?filter[recent][isActive]=1` activates it.

The closure never travels to the browser. The wire carries only the filter's name, label, and shape, and the closure runs on the server each time your application rebuilds the table for a request, which happens at render and again when a bulk action re-resolves its matching set. That is why a "select all matching" bulk action respects a custom filter with no extra work: both paths run the same table definition, so they cannot disagree about what matches.

## A filter that carries a form

A filter is not limited to its own built-in control. `schema()` hands it a form of its own, and any schema component may appear in it, layout components included, so the `Grid`, `Section` and `Fieldset` you already use compose here rather than a parallel vocabulary existing for filters.

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Filters\Filter;

Filter::make('registered')
    ->label('Registered between')
    ->schema([
        Grid::make()->columns(2)->schema([
            DatePicker::make('from')->label('From'),
            DatePicker::make('to')->label('To'),
        ]),
    ])
    ->query(function (Builder $query, array $data): Builder {
        if (($data['from'] ?? null) !== null) {
            $query = $query->whereDate('created_at', '>=', $data['from']);
        }

        if (($data['to'] ?? null) !== null) {
            $query = $query->whereDate('created_at', '<=', $data['to']);
        }

        return $query;
    })
```

The closure receives the field state as `$data` (and as `$state`, the same array), keyed by field name, so the state above is `['from' => ..., 'to' => ...]` with blank fields dropped. Each field's value reaches the URL under its own name, so `?filter[registered][from]=2026-02-01` is the shareable form.

Notice the guard. A schema filter's closure runs on EVERY request, including when no field has a value at all, which is what lets you express "when the range is blank, use a default one". Filament reads it the same way, and its own date range example guards exactly like this. If your closure should do nothing without input, say so with an early return rather than assuming it will not be called.

Two things are refused at construction rather than silently ignored. `schema()` works only on `Filter`, because a select or a ternary applies itself by reading its own state keys, so replacing its control would leave its query looking for keys your schema never supplies. And `default()` cannot sit beside `schema()`, because the fields carry their own defaults and a filter level one would have nothing to apply to.

### Compound fields in a filter form

A `Repeater`, a `Builder` and a `KeyValue` all work in a filter schema, and each reaches your closure in its own shape rather than flattened:

```php
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\KeyValue;
use Oriel\Oriel\Schema\Filters\Filter;

Filter::make('metadata')
    ->label('Metadata')
    ->schema([KeyValue::make('pairs')->keyLabel('Key')->valueLabel('Value')])
    ->query(function (Builder $query, array $data): Builder {
        foreach ($data['pairs'] ?? [] as $key => $value) {
            $query = $query->whereJsonContains('meta->'.$key, $value);
        }

        return $query;
    })
```

`$data['pairs']` is the map the reader typed, keys and all. A repeater's slice is its list of row objects, and a builder's is its list of typed blocks. Each field validates its own slice and refuses a shape it does not recognise, which means an unexpected value drops the filter rather than reaching your closure half-formed.

One shape is deliberately not walked: a compound field nested inside another compound field. A row's values are scalars or lists of scalars, the same rule the rest of the filter state follows, and anything deeper is refused.

## Where the filters render

By default the filter form lives in a popover behind the toolbar's filter button. `filtersLayout()` moves it, over the same vocabulary Filament uses.

```php
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Columns\TextColumn;

Table::make('members')
    ->columns([TextColumn::make('name')])
    ->records([['name' => 'Ada']])
    ->filtersLayout(FiltersLayout::AboveContent)
    ->filtersFormColumns(['default' => 1, 'sm' => 2])
```

The nine placements, and where each paints. `Dropdown` is the default, a popover behind the toolbar trigger. `Modal` is the same form in a dialog. `AboveContent` sits between the table's header region and its toolbar, always visible, and `AboveContentCollapsible` puts that block behind its own toggle. `BelowContent` sits inside the table container after the pagination bar, and renders no trigger at all. `BeforeContent` and `AfterContent` are width bounded blocks before and after the table, each with a collapsible variant that the toolbar trigger toggles.

`filtersFormColumns()` takes the same bounded columns vocabulary as `Grid`, a plain integer or a breakpoint keyed array, and it canonicalises the same way, so a `default` of 1 is implicit and does not travel.

`filtersFormWidth()` bounds the box the form sits in, over the same `Width` enum a modal uses. It is refused for `AboveContent`, `AboveContentCollapsible` and `BelowContent`, because those layouts render the form inline and nothing there reads a width. Filament accepts a width on all three and then quietly ignores it, which is a harder thing to debug than an error at construction.

The form's reset sits in its header, beside the heading where the placement draws one, which is where Filament puts it. `filtersResetActionPosition(FiltersResetPosition::Footer)` moves it beneath the fields, beside Apply. Either way it appears only once a filter is active. The `Modal` layout ignores the position, as Filament's does, and puts the reset after Apply at the foot of the dialog, so naming a position on a modal table is refused when the table is built. This default changed on 2026-09-23 (the reset used to sit beside Apply), and the column manager's reset moved to its header on the same day, so the two resets a table can carry sit in the same place.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\FiltersResetPosition;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('members')
    ->columns([TextColumn::make('name')])
    ->records([['name' => 'Ada', 'role' => 'admin']])
    ->filters([SelectFilter::make('role')->options(['admin' => 'Admin'])])
    ->filtersResetActionPosition(FiltersResetPosition::Footer)
```

Placement changes how deferred application reads. Filters apply behind an Apply button by default, and in the popover that distinction is invisible because the panel closes. In an always visible placement it is on screen: the fields hold what you have typed, while the chips, the trigger badge and the rows all still hold what was last applied. The Apply button is the thing that marks the difference, which is exactly how Filament reads it too.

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

`searchable()` turns the filter's control in the panel into a combobox: a small search box above the option list, narrowing the options as the reader types. Declared options filter in the browser with no server traffic, which suits a list long enough to scan but short enough to serialize.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

SelectFilter::make('team')->relationship('team', 'name')->searchable()
```

### Preloading a searchable relationship filter's options

A searchable **relationship** filter does not ship its options with the page. Its list comes from an endpoint as the reader types, and its first page is fetched when the filters panel opens. `preload()` opts back into shipping the options with the page.

```php
use Oriel\Oriel\Schema\Filters\SelectFilter;

// Lazy: no options on the page, one request when the panel opens.
SelectFilter::make('team')->relationship('team', 'name')->searchable();

// Eager: the options ride the page, so opening the panel costs nothing.
SelectFilter::make('team')->relationship('team', 'name')->searchable()->preload();
```

**This changed in ADR-0061, and it changes what your existing filters do.** Before, every relationship filter preloaded. Now a searchable one does not unless you say so, which is Filament's own default. If you were relying on the old behaviour, add `->preload()`.

On a resource you need nothing else: the resource injects its own options route, the same one it already injects into an async select. Off a resource, give the filter an `optionsUrl()`. A searchable relationship filter that cannot reach an endpoint is refused rather than rendering a list that can never fill.

There is one behaviour change worth knowing about beyond the extra request. A lazy filter has no complete list of options on the server, so it cannot check an applied value against one, and it applies the value as a bound query parameter instead (the same thing an `optionsUrl()` filter has always done). For a relationship filter that stays safe, because an unknown key matches nothing, but the reader sees an empty table rather than an unfiltered one when a stale value is in the URL. A preloaded filter keeps the check, because its list really is complete.

The applied value still reads by name. The filter sends that one value's own label with the page, so the active-filter chip says `Team: Platform` rather than `Team: 4`, and reopening the panel shows which option is selected even when the fetched page does not contain it.

`optionsLimit()` caps one page of search results. It deliberately does not cap a preloaded list, because that list doubles as the check above and a truncated one would start refusing values the filter really offers.

Two shapes are refused rather than quietly doing nothing. `preload()` without `relationship()` has nothing to preload, since declared options already ride the page. `preload(false)` without `searchable()` has no lazy mode to ask for, since the whole list renders anyway.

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

A defaulted filter renders as applied, chip and all, and the reader can still clear it. Clearing writes the parameter as present but empty (`?filter[role]=`), which is how a shared URL says "cleared on purpose" rather than "never touched, apply the default". Note that the clear form sits on the FILTER rather than on any one of its fields, and it is a plain string rather than an array, because an empty array has no URL form to write. A default that is not one of the declared options is dropped rather than applied, the same whitelist every request value passes.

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

### Renaming the buttons

`filtersApplyAction()`, `filtersResetAction()` and `filtersRemoveAllAction()` each hand you the word they would otherwise use and take the replacement back:

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('users')
    ->query(User::query())
    ->columns([TextColumn::make('name')->label('Name')])
    ->filters([SelectFilter::make('role')->options(['admin' => 'Admin'])])
    ->filtersApplyAction(fn (string $default): string => 'Save filters to table')
    ->filtersResetAction(fn (string $default): string => 'Clear the form')
    ->filtersRemoveAllAction(fn (string $default): string => 'Start over')
```

A replaced word takes the place of the localized one rather than sitting beside it, so nothing else on the table has to know you changed it. The reset's word follows it wherever `filtersResetActionPosition()` puts it, the modal's footer included. In Filament each closure receives the whole action and can also change its icon, colour or visibility; here the three are text controls the filter form draws, so a word is all they take. Clearing still clears filters only and leaves a running search alone, whatever you call the control.

## Seeing and removing active filters

The toolbar keeps the search box on the left and gathers the filter controls into a group on the right. That group is where column and bulk controls will join the filter button later, so the layout already reserves their place.

When a filter is active the table shows a row of chips just below the toolbar. The server writes every chip, from the value that was applied, so a chip can never describe a state the rows are not in. A select reads as its label followed by the option you chose, for example Role: Admin, and a multiple select joins its choices into one chip. A ternary shows its true or false label, a base filter's chip is its label alone, a trashed filter's chip is the option you chose with no prefix, and a query builder draws one chip per rule. A filter carrying its own schema draws no chip until you write one, as below, because it has no options to name a value with. Each chip carries a remove control, and the row offers a clear all that removes every filter at once. Chip removal applies immediately even while the panel defers, because removing one filter is a complete intent of its own. The search term is not a chip. It stays in the search box, which is its own place to change or clear it, so clearing the chips leaves a running search untouched. Removing one chip or clearing them all returns the table to the first page, the rule every narrowing change follows.

The chips are for seeing and removing filters, not for setting them. You still choose a filter in the panel behind the filter button, and the panel's reset clears the search and every filter together, which is also what the no results state offers when nothing matches.

`hiddenFilterIndicators()` removes the chip row entirely, for a table whose surrounding page already says what is applied. The filter button keeps its active count, so the reader is never left with no sign that a filter is on. That count is Filament's: a select or a ternary counts once, a query builder once per rule, and any other filter once per chip.

### Writing your own chips

`indicator()` renames the prefix a filter's chip reads with, or takes a whole `Indicator` to use as the chip as it stands. `indicateUsing()` replaces the filter's own chips with yours. It is handed the applied state as `$data` (and `$state`, the same array), and returns one chip, a list of them, or nothing. A string key names the field that chip's removal clears, so a date range can offer one chip per end:

```php
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\DatePicker;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\Filter;
use Oriel\Oriel\Schema\Filters\Indicator;

Table::make('users')
    ->query(User::query())
    ->columns([TextColumn::make('name')])
    ->filters([
        Filter::make('registered')
            ->schema([DatePicker::make('from'), DatePicker::make('until')])
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date)))
            ->indicateUsing(fn (array $data): array => array_filter([
                'from' => isset($data['from']) ? 'Registered from '.$data['from'] : null,
                'until' => isset($data['until']) ? Indicator::make('Registered until '.$data['until'])->color('warning') : null,
            ])),
    ])
```

An `Indicator` also takes `removable(false)`, which draws the chip with no remove control and keeps its filter when the reader clears all; the clear all itself disappears when no chip can be removed. A `removeField()` naming a field the filter does not have is refused when the table renders, where Filament quietly clears the whole filter instead. Filament's `removeLivewireClickHandler()` is not ported: it puts a JavaScript expression on the chip, and Filament overwrites it on every filter chip anyway.

### Renaming the filter button

`filtersTriggerAction()` hands you the trigger's resolved label and icon and takes back whichever you changed:

```php
use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\FiltersTrigger;
use Oriel\Oriel\Schema\Filters\SelectFilter;

Table::make('users')
    ->query(User::query())
    ->columns([TextColumn::make('name')->label('Name')])
    ->filters([SelectFilter::make('role')->options(['admin' => 'Admin'])])
    ->filtersTriggerAction(fn (FiltersTrigger $trigger): FiltersTrigger => $trigger
        ->label('Narrow this down')
        ->icon('funnel'))
    ->hiddenFilterIndicators()
```

The label is the trigger's accessible name and its tooltip, so renaming it renames what a screen reader announces. The icon is a name from the renderer's curated registry. The trigger carries a label and an icon and nothing else, so a closure returning anything but the trigger it was given is refused rather than partly honoured.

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
