# Layout columns

Layout columns turn a table into a list of records instead of a grid of cells. A row becomes a small block of content you compose yourself: a title over its detail on the left, a status and a timestamp trailing right, an optional panel of extra fields that opens on demand.

This is the shape you want for an inbox, a feed, an activity log, or any list that has to stay readable on a phone. It is not the shape you want for a spreadsheet.

## Layout mode is a mode, not a container

The important thing to understand before you reach for these is that they are not additive. Declaring a single layout column anywhere in `columns()` puts the whole table into **columns-layout mode**, and three things switch off:

1. **There is no header row.** No column headings, and no click-to-sort in a heading.
2. **There is no column manager.** `toggleable()` and `reorderableColumns()` have nothing to drive, so the table refuses both.
3. **There are no summaries.** A summary row aligns values under columns, and this mode has no column geometry to align to, so the two are refused together.

This mirrors Filament v5 exactly, including the awkward parts. Oriel could have made containers into ordinary columns that occupy one slot in a normal headed table, which would have kept all three features. It deliberately did not, and [ADR-0034](../adr/0034-summaries-color-and-layout-columns.md) records why.

What you do keep is everything outside the table body: the toolbar, global search, filters and their chips, the selection banner, bulk actions, row actions, pagination, and the empty state. Sorting is still available too, through a control that replaces the header (see below).

## The four containers

### Split

A row of children side by side. `from()` names the breakpoint at which the row becomes horizontal; below it, the children stack.

```php
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\TextColumn;

Split::make([
    TextColumn::make('title'),
    TextColumn::make('received'),
])->from('md');
```

The breakpoint comes from the same bounded vocabulary as every other responsive prop: `default`, `sm`, `md`, `lg`, `xl`, `2xl`. Anything else is refused at construction. Omitting `from()` means horizontal at every width.

### Stack

A column of children stacked vertically, with an alignment and a rhythm.

```php
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;

Stack::make([
    TextColumn::make('title'),
    TextColumn::make('body'),
])->space(2);
```

`space()` takes `1`, `2`, or `3`, matching Filament's three tiers. `alignment()` takes `start`, `center`, or `end`, with `alignStart()`, `alignCenter()`, and `alignEnd()` as sugar. Both are bounded, because the renderer resolves each value through a literal class table and a value with no row would silently render nothing.

### Grid

A responsive grid of children, taking the same breakpoint-keyed track counts as the schema-layout `Grid` node.

```php
use Oriel\Oriel\Schema\Columns\Layout\Grid;
use Oriel\Oriel\Schema\Columns\TextColumn;

Grid::make(['default' => 1, 'md' => 2])->schema([
    TextColumn::make('channel'),
    TextColumn::make('reference'),
]);
```

Note the signature: like Filament's, `Grid::make()` takes the track count and the children arrive through `schema()`. Its three siblings take the children directly.

### Panel

A bordered, padded box around its children, and nothing else. It is one CSS class, which is exactly why it earns a place: it separates a row's secondary content from its primary content without you writing any styling.

```php
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\TextColumn;

Panel::make([
    TextColumn::make('reference'),
]);
```

## Growing

Inside a `Split`, a child fills the free space beside its siblings by default. Call `grow(false)` on the child that should keep its natural width instead. This is available on both containers and plain columns.

```php
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;

Split::make([
    Stack::make([
        TextColumn::make('title'),
        TextColumn::make('body'),
    ]),
    Stack::make([
        TextColumn::make('status'),
        TextColumn::make('received'),
    ])->alignEnd()->grow(false),
])->from('sm');
```

Without the `grow(false)`, the two stacks split the row evenly and the trailing block floats in dead space. Outside a `Split` the flag does nothing, and that inertness is deliberate rather than an oversight.

## Nesting

Containers nest freely and to any depth, and can be mixed with plain columns in the same array. Every lookup the table performs flattens the tree first, so a column nested four levels down is searchable, sortable, and serialized exactly as a top-level one is.

```php
use Oriel\Oriel\Schema\Columns\Layout\Panel;
use Oriel\Oriel\Schema\Columns\Layout\Split;
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('inbox')
    ->columns([
        Split::make([
            Stack::make([
                TextColumn::make('title')->searchable(),
                TextColumn::make('body')->limit(60),
            ])->space(1),
            Stack::make([
                TextColumn::make('read_at')->badge()->sortable(),
                TextColumn::make('created_at')->sortable(),
            ])->alignEnd()->grow(false),
        ])->from('sm'),
        Panel::make([
            TextColumn::make('reference'),
        ])->collapsed(),
    ])
    ->records([
        ['_key' => '1', 'title' => 'Backup finished', 'body' => 'All volumes.', 'read_at' => null, 'created_at' => '2h', 'reference' => 'BKP-1042'],
    ]);
```

## Disclosing part of the row

Any container can be marked `collapsible()`, which puts a disclosure button on each row and hides that container's content behind it. `collapsed()` does the same and starts it closed.

A table supports **one** collapsible container. Filament allows only one too, but silently keeps the last if you mark several; Oriel refuses the second at construction rather than dropping one without saying so.

## Sorting without a header

Sorting still works, and it is still the same URL state governed by the same server-side whitelist. What changes is where the control lives: a "Sort by" and direction pair appears above the list, populated from every `sortable()` column in the tree. It renders only when at least one column is sortable.

This matches Filament v5. An earlier reading of the v5 source concluded that layout mode had no sort affordance at all; it does, and the [ADR-0034 amendment](../adr/0034-summaries-color-and-layout-columns.md) records the correction.

## Row links descend

If the table sets `recordUrl()`, the row's link does not wrap the whole block. It rides the **first eligible text column in flattened document order**, wherever that column sits in the tree.

Eligible means: not carrying its own `url()`, not carrying its own `action()`, not an editable column, and not a copyable swatch. Each of those would put a link or a control inside the row's link, which HTML forbids. Text is preferred over an image or an icon because text is what assistive technology can announce and reach; when no text column is eligible, the first eligible column of any type carries the link, and when nothing is eligible the row renders no link at all and only the guarded row click navigates.

Filament v5 wraps the entire layout tree in one anchor and then wraps a `url()` column in a second one inside it, producing nested anchors that browsers repair. Oriel makes that unrepresentable instead.

The selection checkbox and the row actions sit outside the link, so clicking either never navigates.

## What is refused, and why

Each of these fails at construction rather than being quietly dropped:

| You wrote | Why it is refused |
| --- | --- |
| A summarizer on any column | A summary row aligns values under columns; this mode has none |
| `toggleable()` on any column | No column manager is initialised, so nothing could toggle it |
| `fixed()` on any column | No reordering exists, so there is no drag to opt out of |
| `reorderableColumns()` | Same |
| A second `collapsible()` container | Filament keeps only the last; losing the others silently is worse |
| An empty container | It would render nothing and hide the mistake |
| The same column key twice in the tree | A row is a map keyed by column, so one would silently replace the other |

That last one deserves a note. It is possible in a headed table too, but a header row makes it obvious because you see two identical headings. A layout tree hides it completely, and the tree's shape encourages scattering the same field across containers, so this mode guards it.

## Choosing this mode

Reach for layout columns when the rows are things a person reads rather than values they compare: notifications, comments, audit entries, messages. The reflow is the real prize, since a headed table with six columns is unusable on a phone and a `Split` that stacks below `sm` is not.

Stay with a headed table when the reader needs to scan one attribute down a column, compare rows against each other, total anything, or choose which columns to see. Those are the three features this mode gives up, and none of them comes back.

One thing worth knowing before you commit: a `Stack` keeps its alignment at every width, so an `alignEnd()` trailing block that reads correctly beside its siblings will sit right-aligned under them once the `Split` stacks. Filament behaves identically. If that bothers you on a narrow screen, leave the trailing stack at its default alignment.
