# Column manager

A reader can hide columns they do not need and drag the ones they keep into the order they prefer, and the table remembers both across visits. This is a per reader view preference layered on the column definitions you declare. You opt the table and its columns into the parts you want, the renderer owns the dropdown, the drag, the keyboard reorder, and the persistence, and a table that opts into nothing carries none of the chrome.

The names mirror Filament. Reordering matches Filament exactly: a single table switch, `reorderableColumns()`, with `fixed()` the per column opt out. Oriel still diverges deliberately on persistence, which is the reader's browser rather than the server session. That divergence is recorded in [ADR-0025](../adr/0025-column-manager.md).

## Letting a reader hide a column

`toggleable()` opts a column into the manager's visibility list, so a reader can show or hide it from the dropdown. A column is always visible until it opts in.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')->label('Email')->toggleable()
```

To start a column hidden, so the manager reveals it on demand rather than the reader hiding it first, pass the second argument or call `toggledHiddenByDefault()`. Both read the same, matching Filament's one call idiom.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;

IconColumn::make('subscribed')->label('Subscribed')->toggleable(isToggledHiddenByDefault: true)
```

A hidden by default column starts out of the table and out of the header, and appears the moment the reader ticks it in the manager. If the reader has already saved a preference for this table, their saved choice wins over the default.

## Letting a reader reorder the columns

`reorderableColumns()` turns column reordering on for the whole table, mirroring Filament. Every column then carries a drag grip on its header and can be moved, the keyboard can move it too, and the reader's order is remembered across visits. A table that never calls it shows no grips and no reorder chrome.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->reorderableColumns()
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('email')->label('Email'),
    ])
```

`fixed()` pins a single column so it cannot move. A fixed column is lifted out of the reorderable set and held at the logical start edge (the leading side in the reading direction), in the order you declared it, so the columns that stay reorderable form one contiguous run beside it. A fixed column carries no grip, never moves, and is not a drop target. The selection checkbox and the row actions cell are chrome the renderer always pins outside the column set, so they are never part of the reorder either.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('avatar')->label('Avatar')->fixed()
```

### Pinning a column type by default

An application that always pins a certain column type can register `fixed()` once, through the ADR-0013 `configureUsing` hook, rather than repeating it on every table. Register it in a service provider, and a per column `fixed(false)` still opts that one back into the reorderable run.

```php
public function boot(): void
{
    TextColumn::configureUsing(fn (TextColumn $column) => $column->fixed());
}
```

With no configuration registered no column is fixed, so once a table opts into `reorderableColumns()` every column is reorderable until you pin one.

## What the reader sees

When at least one column is toggleable, a manager button appears in the toolbar's trailing slot, beside the search and filter controls. Opening it lists the toggleable columns as checkboxes and offers a reset. Toggling a checkbox shows or hides that column immediately, and the menu stays open so a reader can adjust several at once. Reset returns the table to the order and visibility you declared and clears the reader's saved preference. A table with nothing toggleable shows no manager button, and a table that is not reorderable shows no grips, so a table that opts into neither carries no chrome at all.

Reordering happens on the header, not in the dropdown. Each reorderable header carries a grip the reader can drag, and every drag interaction has a keyboard equivalent so the capability is reachable without a mouse. Focus the grip and press space or enter to lift the column, move it with the left and right arrow keys, and press space or enter again to drop it, or escape to cancel and return it to where it started. Because the reorderable columns form one contiguous run, the arrows move within that run and never step onto a fixed column. Focus stays on the grip as the column moves, so the arrows keep working without reaching for it again, and the announced position counts among the reorderable columns and its total, advancing by one for each press. Each step is announced through an assertive live region, so a screen reader reads the column name and its new position out loud as it moves.

### Column groups in the manager

A table with [column groups](../tables/columns/overview.mdx) gets the same two controls at the group level. In the manager, a group is one entry with its toggleable members nested beneath it, and its checkbox toggles every one of them together: a group that is off turns fully on, a group that is on turns fully off, and a group that is part way turns fully on. The checkbox reads as mixed while some members are on and some are off, and it also reads mixed when none of the toggleable members is on but a member that cannot be toggled keeps the heading on the screen. A group with no toggleable member has no entry, as a column that cannot be toggled has none. The group's checkbox is named for the group, so a reader using a screen reader hears "Toggle Amounts", and a mixed state is announced as such.

A whole group moves from its heading. The heading carries a grip beside its label, named for the group, and it works exactly as a column's does: drag it, or focus it, press space to lift the group, move it with the left and right arrows past one neighbour at a time, and press space to drop it or escape to cancel. The group travels as one block with its members in their own order, a member the reader or the screen has hidden travels inside it, and nothing can carry a member out of its group or a column into it. The announcement names the group and counts its place among the table's top level entries, an ungrouped column or a whole group each counting once. A group whose members are all `fixed()` is pinned like a fixed column and carries no grip.

## Applying the changes together, or as they are made

The manager stages what the reader picks and applies it when they press Apply. `deferColumnManager(false)` turns that off, so every toggle applies on the click.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('budget')->label('Budget')->toggleable(),
    ])
    ->deferColumnManager(false)
```

Staging is the default, and it did not used to be. A table upgraded to this version draws an Apply button where its toggles used to take effect immediately, and the call above is the one line that restores the old behaviour.

## Drawing the manager as a modal

`columnManagerLayout()` swaps the dropdown for a modal, which has room a popover does not. `columnManagerColumns()` then lays the list out in more than one column, taking a number or a map of breakpoints to numbers, exactly as a layout grid does. It needs the modal: in the dropdown it is refused when the schema is built, because a multi-column grid inside a panel the width of its trigger has no room for a second track.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\ColumnManagerLayout;

Table::make('projects')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('budget')->label('Budget')->toggleable(),
    ])
    ->columnManagerLayout(ColumnManagerLayout::Modal)
    ->columnManagerColumns(2)
```

## Moving the reset, and renaming the trigger

`columnManagerResetActionPosition()` moves the reset control. It sits at the top of the list by default, where Filament puts it and where the filter form's own reset sits, and `ColumnManagerResetPosition::Footer` moves it beneath the toggles beside Apply. This default changed on 2026-09-23: the reset used to sit beneath the toggles, so a table that wants it there again now says so. The modal layout always puts its reset in the modal's footer after Apply, which is what Filament does whatever the setting says, so naming a position on a modal manager is refused when the table is built.

`columnManagerTriggerAction()` hands you the trigger's resolved label and icon to change. It honours those two and nothing else, so a closure that returns anything but the trigger it was given is refused when the schema is built.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\ColumnManagerTrigger;
use Oriel\Oriel\Schema\Enums\ColumnManagerResetPosition;

Table::make('projects')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('budget')->label('Budget')->toggleable(),
    ])
    ->columnManagerResetActionPosition(ColumnManagerResetPosition::Footer)
    ->columnManagerTriggerAction(fn (ColumnManagerTrigger $trigger): ColumnManagerTrigger => $trigger
        ->label('Choose columns')
        ->icon('columns-3'))
```

## How the preference persists

The reader's order and visibility live in their browser's `localStorage`, keyed per table, not in the URL and not on the server. Table state that a link should reproduce, the sort, the search, the filters, and the page, stays in the query string as always. A personal chrome preference does not belong in a shared link, so it is deliberately excluded, and it survives a reload from the reader's own browser instead. On load the stored order is sanitized against the current columns: a fixed column is forced back to the start edge however it was saved, and a key that no longer matches a column is dropped, so a definition change never leaves a stale saved order stuck. The read is guarded for a missing `window`, so server side rendering falls back to the declared defaults, and reset clears the stored key.

Because the preference is the reader's alone, it never travels on the wire, and your table definition is the single source of the defaults every reader starts from.

## When the screen takes a column off

A column that [leaves the screen at a breakpoint](15-responsive-tables.md) with `hiddenFrom()` or `visibleFrom()` is a different question from a toggle. The manager keeps listing the column and keeps the reader's choice about it, but the screen wins: a column the reader switched on that the screen has taken off stays off until the screen returns. It also leaves the reorder run, so the keyboard arrows and the position announcements count only the columns that are drawn, and a column that is off the screen keeps its slot and rejoins the run there.

What the screen did is never stored. The preference above holds the reader's choices alone, so opening the same table on a phone and on a desktop does not rewrite one with the other.

Design rationale: [ADR-0025 Column manager](../adr/0025-column-manager.md), building on [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0013 Global configuration](../adr/0013-global-configuration.md), and [ADR-0024 Column display breadth](../adr/0024-column-display-breadth.md).

Related pages: [Columns](../tables/columns/overview.mdx), [Getting started](01-getting-started.md), [Bulk actions](../tables/actions/bulk.mdx).
