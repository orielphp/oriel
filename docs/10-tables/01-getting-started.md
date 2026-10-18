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

Given a closure instead of an array, `records()` becomes a custom data source: the table hands the closure the reader's validated sort, search, filters and page, and the closure fetches that page from wherever your data lives. See [custom data](14-custom-data.md).

A table takes one source or the other. Setting both `query()` and `records()` throws an `InvalidArgumentException` as you build it.

## Narrowing the query

`modifyQueryUsing()` appends a scope to a table's `query()`, as Filament's does. The closure receives the builder as `$query` and narrows it in place, and the table runs it on every read of its own query: the rows and their count, the search, the filters, the summaries, a selection and select all, a reorder, an export, and the lookup of one row for its modal.

```php
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('active-projects')
    ->query(Project::query())
    ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'active'))
    ->columns([TextColumn::make('name')->searchable()])
```

Calling it again adds a second scope that runs after the first. A closure may also ask for `$isResolvingRecord`, which is true while the table looks one row up by its key and false otherwise, for a scope that should differ there.

Three things differ from Filament, all on the side of the closure being unable to do harm.

- **What the scope adds to the where clause is one group.** Eloquent leaves a leading `orWhere` loose, and `orWhere('status', 'draft')` written first would have widened the whole query around it, tenant constraint included. The wheres a scope adds are wrapped as one `AND` group whatever their shape, so an `orWhere` inside it only widens the scope. Search and filters land inside the scope for the same reason.
- **An ordering it adds is the table's base ordering.** A sort the table resolves replaces it, as it replaces any base order (see [what a base query's own order means](#what-a-base-querys-own-order-means)).
- **It returns the builder it was given, or nothing.** Filament lets a scope return another builder and carries on with that one; here a different builder is refused, naming the closure, because it would slip out from under the group.

A table fed by `records()`, an array or a closure, has no query to narrow, and `modifyQueryUsing()` on one is refused when the table is built rather than ignored. Apply the scope inside a `records()` closure, which builds its own query.

Design rationale: [ADR-0120 The small tails](../adr/0120-the-small-tails.md).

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

A tiebreaker only breaks a tie, which is worth being precise about. Every unread row ties on `read_at`, so `created_at` orders that whole group. The read rows have distinct `read_at` values, so the primary orders them by when they were read and `created_at` never applies to them. If you want one order across every row, order by an expression instead (below).

When the reader clicks a header, the clicked column takes the primary slot and every declared pair it did not name stays behind it as a tiebreaker. So sorting the table above by `read_at` descending still lists the newest row first inside each group. A tiebreaker is a property of the table, not of the reader: it has no header control and never appears in the URL, so the `sort` parameter still carries one column.

## Ordering by an expression

Some orders cannot be stated as a column and a direction at all. "Unread first, newest throughout" is one, and it is the case the tiebreaker above cannot reach. `SortExpression` states those, as a small vocabulary rather than as SQL.

### Ordering by whether a value is missing

`SortExpression::nullness()` orders by whether a column is null, and by nothing else.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Support\SortExpression;

Table::make('notifications')
    ->columns([
        TextColumn::make('read_at')->label('Read')->sortable(),
        TextColumn::make('created_at')->label('Received')->sortable(),
    ])
    ->defaultSort([SortExpression::nullness('read_at'), 'created_at' => 'desc'])
    ->records([
        ['read_at' => null, 'created_at' => '2026-07-26 09:00:00'],
    ])
```

That is "unread first, newest throughout". Because the expression ranks rows only by whether `read_at` is set, it leaves every row tied within its group, so `created_at desc` orders the read rows and the unread rows alike. The null rows lead by default; `nullsLast()` puts them at the end.

### Placing nulls within a value order

`nullsFirst()` and `nullsLast()` are a different thing, and the difference matters. They place the null rows within an order that still sorts by the value.

```php
use Oriel\Oriel\Schema\Support\SortExpression;

SortExpression::column('due_date')->ascending()->nullsLast()
```

That is "soonest first, undated last". Use it when the column's values are what you are ordering by and the nulls simply need somewhere to go. Use `nullness()` instead when you want the missing-or-not grouping and something else to order within it: `column('read_at')->nullsFirst()` still sorts the read rows by when they were read, which is exactly what "unread first, newest throughout" does not want.

### Falling back to another column

`SortExpression::coalesce()` orders by the first non-null value across a chain.

```php
use Oriel\Oriel\Schema\Support\SortExpression;

SortExpression::coalesce('due_date', 'created_at')->ascending()
```

That is "soonest first, and a task with no due date sits by its age" rather than piling the undated rows at one end. Only the first column has to be a declared column; a fallback is a value no column shows.

### Defining what ordering by a column means

`sortable()` takes a `sortUsing:` closure, which receives the resolved direction and returns an expression. It applies wherever that column is ordered by name, whether a reader clicked it or a `defaultSort()` named it, so the column sorts one way everywhere.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Support\SortExpression;

TextColumn::make('due_date')
    ->label('Due')
    ->sortable(sortUsing: fn (string $direction): SortExpression => SortExpression::column('due_date')
        ->{$direction === 'desc' ? 'descending' : 'ascending'}()
        ->nullsLast())
```

An expression passed to `defaultSort()` is used literally and is not routed through the column's own definition, so a table can override what one of its columns usually means.

### What the vocabulary refuses, and what to do instead

There is no raw SQL string here, no arbitrary function call, no `CASE`, and no closure that hands you the query builder to put one in. That is deliberate rather than unfinished.

Ordering is the one query surface that reads a request parameter. `?sort=` chooses among the columns you marked `sortable()`, and everything the expression compiles comes from column keys you declared plus fixed literals, so no request value can ever reach composed SQL. Keeping that true by construction is worth more than a general-purpose hatch, and it is checked mechanically: the package analyses at PHPStan level 9 with no baseline and no suppressions, so a loosely typed value reaching the composer is a build error rather than a review comment. A column name that is not a plain identifier or a JSON path is refused outright rather than escaped.

**If you need an order the vocabulary cannot state, order your base query and declare no sort.** The rules above already cover it: a table that resolves no sort leaves the query's ordering exactly as it is, so your `orderByRaw()` reaches the driver untouched.

```php
Table::make('reports')
    // Your SQL, your responsibility, and the table does not touch it.
    ->query(Report::query()->orderByRaw('some_expression(?) desc', [$value]))
    ->columns([
        TextColumn::make('name'),
    ])
```

The trade is that such a table has no sortable headers for that order, which is the honest consequence: the table cannot offer a reader a control over an order it cannot compose.

Filament has no equivalent vocabulary. Its `defaultSort()` closure form and its `sortable(query:)` closure both hand you the Eloquent builder to mutate, and Oriel offers neither on purpose. `sortUsing:` is named for what it does rather than for a query it never receives.

### How an expression composes with a reader's sort

Exactly as a plain pair does, which is the point of stating it as one mechanism.

- With no request sort, the declared members apply in order.
- A clicked column takes the primary slot, and every declared member it did not name stays behind it as a tiebreaker.
- A clicked column that names a declared member drops that member rather than contradicting it.
- Only the primary reaches the wire, as one column and one direction. An expression's shape never does, so the header affordance is unchanged whether a table orders by a column or by a chain.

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

### The primary key behind every order

Whatever order a table ends up with, the model's primary key is added behind it, in the same direction. You never write it and it changes nothing you can see on a single page. It matters at a page boundary.

An order that is not **total**, meaning one where two rows can be equal, leaves those rows in whatever sequence the database feels like returning. That sequence is free to differ between two queries, so a reader paging through `name asc` over two rows called "Ada" can see one of them twice and the other never. Adding the key makes the order total, so every page agrees with every other page.

It applies to a base query's own order too, and that does not contradict the rule above: nothing is reordered, so a relation's `->latest()` still decides the order and the key only settles the rows it leaves tying.

Turn it off with `defaultKeySort(false)`, which is what a model with no primary key needs:

```php
use App\Models\Reading;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('rows')
    ->query(Reading::query())
    ->columns([TextColumn::make('taken_at')->sortable()])
    ->defaultKeySort(false)
```

Know what you are taking on when you do: a tying row can then appear on two pages or on neither, exactly as any unstable paginated order behaves. If your order is not already total, state the rest of it yourself with a composite `defaultSort()`.

The key is skipped when your own order already reaches it, so `defaultSort('id', 'desc')` orders by `id` once rather than twice.

## Choosing the page sizes

By default the table shows ten rows a page and offers five, ten, twenty five, and fifty in the per page selector, which are Filament's defaults. `defaultPaginationPageOption()` sets the starting page size, and `paginationPageOptions()` sets the choices the selector offers. Both follow Filament's names.

When you set the options and not the default, the table starts on ten if your options offer it and on your first option otherwise, as Filament does, so `paginationPageOptions([15, 30, 50])` starts on fifteen. A default your options do not offer is refused when the table is built, because the selector would show no choice. Filament quietly switches to the first option instead.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->defaultPaginationPageOption(25)
    ->paginationPageOptions([25, 50, 100])
    ->records([
        ['name' => 'Ada Lovelace'],
    ])
```

The pagination bar sits beneath the table. A record summary reads on the leading edge, such as Showing 1 to 10 of 57 results, the per page selector sits in the middle, and a numbered pager with its previous and next controls sits on the trailing edge. The summary and the control labels are chrome Oriel owns and localizes; see [Localization](../12-localization.md).

### Offering every row on one page

`'all'` is a page size like any other, and it means every row matching the table's current search and filters.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->paginationPageOptions([25, 50, 100, 'all'])
    ->records([
        ['name' => 'Ada Lovelace'],
    ])
```

It is not in the default list, so it appears only where you write it, and that is the whole safety story. **Size the table before you offer it.** Choosing it loads and serializes every matching row, so on a table that can grow without bound it is a page a reader can hang the browser with. Oriel puts no ceiling on it, for the same reason it puts none on `paginationPageOptions([1000000])`: the option list is your declaration, and a request can only choose from it. A `?per_page=all` aimed at a table that never offered the option resolves to the default, exactly like any other value that is not on the list.

With `'all'` selected there is only ever one page, so the numbered pager and the previous and next controls have nothing to draw and disappear. The per page selector stays, which is how a reader gets back out. The two summary rows collapse onto each other too: a page summary over every row and a total summary over every row are the same number, correctly.

### Switching pagination off entirely

`paginated(false)` removes the pagination bar and serves every matching row on one page. It is the right call for a table whose size you control, such as a pivot list or a settings table: a pager, a page size selector and a "showing 1 to 3 of 3" summary are three controls that can never do anything.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('labels')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->paginated(false)
    ->records([
        ['name' => 'Backend'],
    ])
```

The whole bar goes as one unit. There is no way to keep the per page selector without the pager, which is Filament's shape too. It takes a closure, so the decision can be a request-time one.

Two things to know. The choice is not the same as `'all'`: `'all'` is a page SIZE a reader picks and can pick their way back out of, while this removes the choice from the table. And there is a quirk in Filament's own signature that is ported rather than dropped: `paginated()` also accepts an array, which forwards to `paginationPageOptions()` and switches pagination back ON. So `paginated(false)->paginated([25, 50])` paginates. Write the two calls separately if you mean both things.

Summaries behave correctly without being told: an unpaginated table has one page, so the page summary row and the total summary row would be the same number, and only the total row is emitted.

## Classing a row by what is in it

`recordClasses()` puts classes on a row, decided per record.

```php
use App\Models\Project;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([TextColumn::make('name')])
    ->recordClasses(fn (Project $project): array => [
        'font-medium' => $project->is_featured,
        'opacity-70' => $project->status === 'done',
    ])
    ->query(Project::query())
```

Four forms are accepted, all of them Filament's: a plain string applied to every row, a closure returning a string, an array whose string keys are classes applied when their value is truthy, and `null` for none. The conditional array above is the same shape Laravel's own `@class` directive takes.

The closure receives the record, and the class list is resolved on the server, so the row carries one finished class string rather than a rule the renderer has to interpret.

Two things worth knowing.

The classes compose with the row's other treatments rather than replacing them. A [striped](#striping-the-rows) row keeps its tint, a navigable row keeps its pointer, and the author's classes are applied last so a deliberate per-row treatment wins.

And the class names have to exist in your stylesheet. A class named only in PHP is invisible to a Tailwind content scan that looks at templates, so either keep the names somewhere the scan reaches or add them to your safelist. This is the same caveat any server-decided class carries; it is not specific to Oriel.

## Jumping to the first or last page

`extremePaginationLinks()` adds a jump-to-first and a jump-to-last control beside the numbered pager.

```php
Table::make('projects')
    ->columns([TextColumn::make('name')])
    ->extremePaginationLinks()
    ->query(Project::query())
```

They sit inside the same gate the numbered pager is behind, so a table that fits on one page draws neither, and the page-size control stays visible either way. Both are icon-only and carry an accessible name, which Filament's own pair does too.

## Paging without a count

The numbered pager needs the total, which is a `COUNT` over the whole filtered set on every request. On a large table that count is the slow part, and `paginationMode()` skips it, under Filament's names:

```php
use App\Models\Task;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\PaginationMode;

Table::make('activity')
    ->columns([TextColumn::make('title')])
    ->paginationMode(PaginationMode::Simple)
    ->query(Task::query()->latest('id'))
```

`PaginationMode::Simple` pages by number and asks the database for one row more than the page holds, which is how it knows there is a next page. `PaginationMode::Cursor` pages by the last row's own values instead of an offset, which stays fast however deep a reader goes and never skips or repeats a row when rows are inserted above the page. `PaginationMode::Default` is the numbered pager.

Both draw what Filament draws for them: a Previous control and a Next control, each only where there is a page that way, beside the page-size control, and no summary and no numbered items, since neither knows how many pages there are.

A cursor is URL state like a page number. It rides the table's own page key (`page`, or `tasks[page]` under a [query string identifier](#naming-the-table)) as an opaque token, so a cursor page can be bookmarked and shared, and a sort, a search or a filter change starts it from the first page again. A token is unsigned, so a reader can edit one by hand: one that no longer matches the table's order starts at the first page rather than failing, and so does a simple page number past the end.

Four things to know.

- A cursor can only order by plain columns on the table, because the token carries the last row's values for each one. A sortable column, a default sort or a group over a relation or JSON path is refused at build time on a cursor table, with the column named. Simple mode has no such limit.
- Extreme links need a last page, which neither mode knows, so `extremePaginationLinks()` beside either is refused rather than drawn and ignored.
- A table with bulk actions still counts, because "select all matching" is sized by the matching total. Filament does the same in the same case, and a table with no selection keeps the saving.
- Saved views never capture the page ([ADR-0069](../adr/0069-saved-views-and-session-persistence.md)), so a view applied while a reader is deep in a cursor starts at the first page like any other state change. The two need nothing from each other.

A [deferred](#deferring-the-loading-of-records) table pages the same way: the first response carries no pagination at all, and the follow-up is sent from the same URL, so it reads the cursor back off the page key.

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

That action stays mounted at all times and is merely disabled while nothing is selected, which is what makes it safe in a region that never hides. See [Selecting without a bulk action](../tables/actions/bulk.mdx).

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

`emptyStateIcon()` draws a glyph above the heading, named from the same curated icon set the rest of the package uses. There is no default, so a table shows no icon until you name one, and a name the renderer does not know draws nothing and says so in development.

`emptyStateActions()` puts real actions under the description, which is where the thing that would fill an empty table belongs. They are ordinary `Action` components, so everything an action can do works here, including a confirmation or a modal form.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->emptyStateHeading('No members yet')
    ->emptyStateIcon('inbox')
    ->emptyStateActions([
        Action::make('Invite a member')->url('/members/invite'),
    ])
    ->records([])
```

A table emptied by a search or a filter shows a different empty state, with its own wording and a control that clears them. That one is not yours to set, because a reader who has filtered everything away needs the way back rather than the words you wrote for a table nobody has touched yet.

## Adding columns to a set someone else declared

`columns()` replaces the whole set. `pushColumns()` appends to it, which is what you want when a column should reach every table without each one restating it.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::configureUsing(function (Table $table): void {
    $table->pushColumns([
        TextColumn::make('created_at')->label('Created')->since(),
    ]);
});
```

Order matters, and it matters the same way it does in Filament: `columns()` resets first, so a table's own `columns()` call after a push discards the pushed columns. `Table::configureUsing()` runs inside `make()`, before any per-instance setter, so the example above appends after each table has declared its own.

A pushed column whose key collides with a declared one is refused. Filament replaces the existing column silently, which means a global push can take over a column an author configured by hand without saying so. If you mean to replace the set, `columns()` is the call that does it.

## Striping the rows

`striped()` draws every second row on a tinted background, which makes a wide table easier to read across.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('status')->label('Status'),
    ])
    ->striped()
    ->query(Project::query())
```

It takes a closure too, so a table can stripe itself only under a condition you decide.

The first row is bare and the second is tinted, which is Filament's own alternation. When the table is grouped, the pattern restarts at every group header, so no group ever opens on a tinted row.

`striped()` and [layout columns](08-layout-columns.md) are mutually exclusive, and calling both throws. Layout columns replace the table's rows with a headerless list, so there is nothing to stripe. Filament accepts the call in that mode and quietly draws nothing.

## How the table state travels

The table's sort, page, and page size live in the URL query string, following the spatie/laravel-query-builder conventions, so `?sort=-created_at&page=2&per_page=25` reads as newest first, second page, twenty five to a page. A minus sign in front of the sort column reverses the order. Because the state is in the URL, a link reproduces the exact view, and your controller may hand the same request to spatie's query builder if you want that package to apply the sort.

Only a column marked `sortable()` may be sorted, and a sort naming any other column is ignored rather than applied, so a hand edited URL can never sort by a column you did not offer. The page and the page size are held within the bounds the table declares.

## Acting on rows

A table can carry actions as well as columns. A row action sits on each row and acts on that one record; see [Row actions](../tables/actions/row.mdx). A toolbar action sits above the table: a bulk action acts on the rows a reader selects, and a plain action, such as a create button, is always available. Both are registered with `toolbarActions()`; see [Bulk actions](../tables/actions/bulk.mdx).

## Deferring the loading of records

`deferLoading()` lets a table's rows arrive after everything else on the page has already painted, which is useful when a table's own query is the slow part of an otherwise fast page. It takes a closure too, so you can defer only under a condition you decide.

```php
use App\Models\Order;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('orders')
    ->query(Order::query())
    ->columns([
        TextColumn::make('reference')->label('Reference')->sortable(),
    ])
    ->deferLoading()
```

On every full response, a first load, an in-app arrival, or the redirect after a same-page action, the table sends its heading, its toolbar (the search box, the filters trigger, saved views, and the column manager), its header row, and the reader's current sort, search, filters, and grouping. It withholds its rows, its pagination, its group runs, its summaries, and its poll, and none of the table's own query, search, or filter closures run. The renderer paints the table's own loading body while it waits: skeleton rows under the real header row, marked `aria-busy`, with "Loading..." announced in a polite live region for a reader who cannot see the shimmer. It then fetches the rows through the same request a sort would make, so if you sort, search, or filter the table before the rows arrive, that interaction simply fills the table rather than waiting for a separate load.

`deferLoading()` is refused on a table fed by `records()`: those rows are already built by the time the page serializes, so deferring them would withhold no work. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the mechanism behind this, including keys, refusals, and how a table's deferral compares with a container's.

Design rationale: [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), [ADR-0002 Wire protocol](../adr/0002-wire-protocol-v1.md), and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Columns](../tables/columns/overview.mdx), [Row actions](../tables/actions/row.mdx), [Bulk actions](../tables/actions/bulk.mdx), [Rendering schemas](../03-rendering-schemas.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
