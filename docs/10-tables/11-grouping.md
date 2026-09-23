# Grouping records

A grouped table keeps rows that share a value together and puts a heading above each run. The reader picks which value to group by from a control in the toolbar, and the choice lives in the URL, so it survives a reload and can be shared.

## Declaring the groups

`groups()` lists the ways the table may be grouped. Each `Group` is named by an id, which is also the column it reads unless you say otherwise.

<!-- oriel:parity nodes/table-record-groups.json -->
```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role'),
        TextColumn::make('team')->label('Team'),
    ])
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner', 'team' => 'Analytical'],
        ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner', 'team' => 'Analytical'],
        ['_key' => '3', 'name' => 'Alan Turing', 'role' => 'member', 'team' => 'Bletchley'],
        ['_key' => '4', 'name' => 'Katherine Johnson', 'role' => null, 'team' => 'Langley'],
    ])
    ->groups([
        Group::make('role')
            ->collapsible()
            ->getDescriptionFromRecordUsing(fn (array $record): ?string => $record['role'] === null
                ? null
                : "Everyone whose role is {$record['role']}"),
        Group::make('team'),
    ])
    ->defaultGroup('role')
    ->collapsedGroupsByDefault();
```

Declaring `groups()` without a `defaultGroup()` gives you a table that opens ungrouped, where grouping is something the reader turns on. Declaring `defaultGroup()` opens grouped, and the reader can still pick another group or turn grouping off entirely.

`defaultGroup()` has to name a group you declared. Filament v5 accepts an unrecognised id and quietly builds an ad-hoc group for it, so a typo there silently groups by a column nobody declared and that the selector can never offer again; here it is refused by name.

## What a heading says

The heading is built on the server, and that is not an implementation detail you can route around: the title can come from a closure, and a closure cannot travel to the browser. So the client renders the string it is given and derives nothing.

By default the title is the grouped value, prefixed with the group's label, which gives you `Role: owner`. `titlePrefixedWithLabel(false)` drops the prefix and leaves `owner`. A record whose grouped value is null or empty is a group of its own rather than an error, and its heading reads `None`, because "no owner" is an answer worth showing.

Two methods let you replace what the heading says.

```php
use App\Models\Project;
use Oriel\Oriel\Schema\Components\Table\Group;

Group::make('done')
    ->label('Progress')
    ->titlePrefixedWithLabel(false)
    ->getTitleFromRecordUsing(fn (Project $record): string => $record->done ? 'Completed' : 'Outstanding')
    ->getDescriptionFromRecordUsing(fn (string $title): string => "All the {$title} work");
```

`getTitleFromRecordUsing()` receives the record and the resolved key. `getDescriptionFromRecordUsing()` receives the record and the resolved title, and returning `null` simply leaves that heading without a description, so you can describe some groups and not others.

There is a third method you will not need often. `getKeyFromRecordUsing()` replaces the group's identity rather than its display. Identity is what decides where one run ends and the next begins, and what a fold remembers, so change it only when the column's own value is the wrong thing to compare.

That split matters more than it looks. Oriel opens a new group when the KEY changes, never when the rendered title changes. Filament v5 compares titles, and keys its fold state on them too, so two neighbouring groups that happen to render the same text merge under a single heading and fold together. A title closure is under no obligation to produce a different string for every group, so that is reachable rather than theoretical. Here two same-titled neighbours render two headings, which looks redundant and is honest.

## Grouping a date column by its day

A datetime column groups every distinct timestamp on its own unless you say otherwise. `date()` folds it to the day:

```php
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('posts')
    ->groups([Group::make('published_at')->label('Published')->date('l j F Y')])
    ->defaultGroup('published_at')
```

The group's key becomes the ISO day, so two rows an hour apart share a heading. The argument is the heading's format, in the same PHP date tokens `displayFormat()` takes on a date field, and it is optional: `date()` on its own leaves the heading reading as the ISO day the key already is.

Filament formats this heading through a table-level default date format. Oriel has no such setting, so the format rides the group that uses it rather than being invented for one member.

## Ordering

Grouping states an order, and it states the first one. The reader's own sort still applies, inside each group rather than across the table, which is the only reading under which a group's rows stay together. Filament v5 does the same.

A group can read through a relation, using the same dot path a column does.

```php
use Oriel\Oriel\Schema\Components\Table\Group;

Group::make('owner.name')->label('Owner');
```

The path is resolved and ordered exactly the way a sort over the same path is: one correlated sub-select per row, no join on the outer query, and to-one relations only, because an order needs one value per row and a to-many hop offers many. See [Sorting](01-getting-started.md) for the whole contract, which grouping simply reuses.

One case behaves differently from v5 on purpose. If the reader clicks the header of the very column the table is grouped by, that click steers the group's own direction instead of adding a second, unreachable clause behind an identical one. v5 emits both, leaving dead SQL and a header arrow pointing a way the query does not go.

There is no `orderQueryUsing()`. Filament offers one, and Oriel refuses the same escape hatch here that it refuses on `defaultSort()` and `sortable()`: order your own base query and the table leaves that ordering alone. See [Sorting](01-getting-started.md).

## Folding a group away

`collapsible()` puts a control in the heading that folds the group's rows away, and `collapsedGroupsByDefault()` on the table starts every group folded.

```php
use Oriel\Oriel\Schema\Components\Table\Group;

Group::make('status')->collapsible();
```

Folding is entirely a browser-side thing. It makes no request, it writes nothing to the URL, and it does not survive a reload, which is exactly what Filament v5 does with its own. Picking a different group clears the folds, since the previous group's runs no longer exist.

## Groups and pages

A group is not a page. Grouping orders the rows so a group's records sit together, and pagination then takes its window over that order without consulting the groups at all, so a group larger than the page splits across pages. Filament v5 does the same.

What Oriel adds is that it says so. The heading at the top of a page whose group started on the previous page reads `Status: active (continued)`, so a reader can tell a group that carries over from one that begins there. v5 re-renders an identical heading and leaves the two indistinguishable.

If a table's groups are the point of it, offering the `all` page size is the natural companion, because it puts every matching row on one page and no group can split at all.

```php
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('tasks')
    ->groups([Group::make('status')])
    ->paginationPageOptions([10, 25, 'all']);
```

Offer it where the result set is bounded by something, the way a project's tasks are bounded by the project. A top-level index over a table that grows without limit is where "all" turns one click into an unbounded query. See [Getting started](01-getting-started.md) for the rest of the pagination surface.

## The selector

A grouped table renders a "Group by" control in its toolbar, plus a direction control once a group is chosen. Both write one query-string parameter, `group`, in the same dialect the sort parameter uses: `?group=status` ascending, `?group=-status` descending, and an empty value for ungrouped.

Choosing a group returns the reader to the first page. Every other table control does this, and grouping reshuffles the result set more thoroughly than any of them. Filament v5 does not: its own page-reset hook is misnamed and never fires, so a v5 reader who regroups keeps the page number they were on while every row underneath it changes.

Two methods hide parts of the control.

```php
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('tasks')
    ->groups([Group::make('status')])
    ->defaultGroup('status')
    ->groupingSettingsHidden()
    ->groupingDirectionSettingHidden();
```

`groupingSettingsHidden()` removes the control entirely, which is how you ship a table that is always grouped one way. `groupingDirectionSettingHidden()` keeps the group selectable but fixes its direction.

## Selecting a group

Selection still works on a grouped table, and each heading grows a checkbox for its group. The checkbox selects the WHOLE group: every record in it across every page of the current search and filters, which is Filament's default. Ticking "Status: active" on page one also selects the active records on pages two and three, and a bulk action receives all of them. The records join the selection you already have, so an explicit selection gains them and, after "Select all", they leave the except list; a bulk action's route resolves the result through `selectedKeys()` exactly as before. A heading's checkbox reads checked once its whole group is selected, and indeterminate while only part of it is.

`selectCurrentPageOnly()` keeps the checkbox on the page, as in Filament, where it ticks only the group's rows the reader can see. The checkbox respects `maxSelectableRecords()` as the others do: a group larger than the cap still allows is disabled, with the limit as its name, and at a cap of one there is no heading checkbox at all, which is Filament's single-selection mode. The same call also withholds the "Select all" offer (see [bulk actions](05-bulk-actions.md#restricting-the-selection-to-the-current-page)). A `records()` table is a single page, so its group checkbox covers the whole group either way.

`selectGroupsOnly()` removes the two controls that select across groups in one click, the page checkbox and the "Select all" offer, and keeps the row checkboxes and the heading checkboxes, as Filament's does.

<!-- oriel:parity nodes/table-select-groups-only.json -->
```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role'),
        TextColumn::make('team')->label('Team'),
    ])
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner', 'team' => 'Analytical'],
        ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner', 'team' => 'Analytical'],
        ['_key' => '3', 'name' => 'Alan Turing', 'role' => 'member', 'team' => 'Bletchley'],
        ['_key' => '4', 'name' => 'Katherine Johnson', 'role' => null, 'team' => 'Langley'],
    ])
    ->groups([
        Group::make('role')
            ->collapsible()
            ->getDescriptionFromRecordUsing(fn (array $record): ?string => $record['role'] === null
                ? null
                : "Everyone whose role is {$record['role']}"),
        Group::make('team'),
    ])
    ->defaultGroup('role')
    ->collapsedGroupsByDefault()
    ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
    ->selectGroupsOnly();
```

Filament's documentation says this flag prevents selecting across several groups at once. What Filament does is remove those two controls and nothing more: its row checkbox does not read the flag, so a reader can still tick rows, or whole groups, from several groups there, and can here too.

To find a group's records beyond the page, the server keys every row the way a heading is keyed, so the blank group collects both `NULL` and empty values. That keying runs in SQL, so on a `query()` table a group whose key comes from `getKeyFromRecordUsing()`, or from an accessor on the group column, is refused while its checkbox spans pages; `selectCurrentPageOnly()` or a `records()` source keeps either. It costs one grouped query over the group's stored values, shared with the per-group summaries when a column is summarized, and one read of the rows in the page's groups. Each heading carries its group's keys, so a group of many thousands of records sends that many keys with every page it appears on, which is Filament's cost too.

## What grouping does not change

The footer under a grouped table still totals the whole filtered result set.

## A summary row per group

When a grouped table summarizes a column, each group also gets a summary row of its own, directly after its last record and headed with the group's title, for example "Status: active summary". It covers the WHOLE group across every page, the same aggregates as the footer over that group's rows, so it is the server's number rather than a sum of the rows on screen. A group that runs past the end of a page shows its row on the page where it ends, which is Filament's rule, and a folded group keeps its row in view. The rows appear whenever a column is summarized, even with `summaries(page: false, all: false)`, which only turns the footer off.

They cost a flat number of queries however many groups there are: one grouped query, one read of a sample row per group to key it exactly as the page's rows are keyed, and one single-row read when there is a next page. A `using()` summarizer adds one query per group on the page, scoped to that group. A group whose key comes from `getKeyFromRecordUsing()`, or from an accessor on the group column, is refused on a summarized `query()` table, because the grouped query runs in the database over the stored value and cannot reproduce a PHP closure; a `records()` table reads its keys in PHP, so it keeps either.

On a case-insensitive collation such as MySQL's default `utf8mb4_0900_ai_ci`, two groups whose keys differ only by case (`Apple` and `apple`) are one value to the database, so its grouped query gives them one combined summary, shown on one of the two, and its ordering can interleave their rows; the same equality reaches the heading checkbox, where the second spelling finds no records beyond the page and draws no checkbox. Oriel groups by the database's own equality rather than overriding it, and a binary collation on the group column keeps them apart.

A `date()` group has the same kind of limit. Its summaries and its checkbox read each stored value's day in the database, and a heading reads it in PHP, in the application's timezone. For a datetime column Laravel wrote, the two agree. A timestamp that carries its own offset (for example `2026-03-04T20:00:00Z` inside a JSON path), read in an application timezone other than UTC, can fall on one day in the database and the next in PHP, and then the group it heads can miss that row from its total and from its checkbox beyond the page.

## Showing only the groups

`groupsOnly()` turns a grouped table into a report: each group becomes one summary row, headed with the group's title, and no record is shown.

<!-- oriel:parity nodes/table-groups-only.json -->
```php
use Oriel\Oriel\Schema\Columns\Summarizers\Range;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Table\Group;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role'),
        TextColumn::make('hours')->label('Hours')->summarize([Sum::make(), Range::make()->label('Range')]),
    ])
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner', 'hours' => 12],
        ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'owner', 'hours' => 8],
        ['_key' => '3', 'name' => 'Alan Turing', 'role' => 'member', 'hours' => 5],
        ['_key' => '4', 'name' => 'Katherine Johnson', 'role' => null, 'hours' => 3],
    ])
    ->groups([Group::make('role')])
    ->defaultGroup('role')
    ->toolbarActions([BulkAction::make('Archive selected')->action('/members/archive')])
    ->groupsOnly();
```

It applies while a group is active. Every group of the current search and filters appears on one page, as in Filament, so there is no pager; there are no records for the reader's sort to order, so the sort controls leave the header; and there is nothing to select, so the checkboxes leave too. The footer keeps its total. When the reader turns grouping off, the table is an ordinary one again, paginated and sortable, where Filament keeps pagination and sorting switched off whenever the flag is set, grouped or not.

No record is fetched. The rows come from the one grouped query the summary rows already run, plus one read of a sample record per group for its title and description, where Filament loads every matching record to find where each group ends. `groupsOnly()` needs `groups()` and a summarized column, and it is refused without either, because the table would have nothing to show.

Reordering and grouping can both be declared on one table, and they take turns. While the reader is in reorder mode the table is ordered by its sequence column, so grouping stands aside and its control disappears; leaving the mode brings both back. This is v5's behaviour too.

Grouping is not available in columns-layout mode, which renders a list of records rather than a table body, so there is no row for a heading to sit between. Declaring both is refused at construction rather than silently ignored.
