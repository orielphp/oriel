# Column manager

A reader can hide columns they do not need and drag the ones they keep into the order they prefer, and the table remembers both across visits. This is a per reader view preference layered on the column definitions you declare. You opt each column into the parts of it you want, the renderer owns the dropdown, the drag, the keyboard reorder, and the persistence, and a table that opts into nothing carries none of the chrome.

The names mirror Filament. Oriel diverges deliberately on reordering, which is per column here rather than a single table flag, and on persistence, which is the reader's browser rather than the server session. Both divergences are recorded in [ADR-0025](../adr/0025-column-manager.md).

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

## Letting a reader reorder a column

`reorderable()` opts a column into drag reordering. A grip handle appears on the column's header, and dragging it to a new position rewrites the order. A column is fixed in place until it opts in.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('name')->label('Name')->reorderable()
```

`fixed()` is the explicit opposite, and the way to pin one column back when your application has flipped the default (see below). A fixed column carries no grip, never moves, and is not a drop target, so the reorderable columns rearrange among themselves while the fixed ones hold their place. The selection checkbox and the row actions cell are always pinned and are never part of the column set.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('id')->label('ID')->fixed()
```

Unlike Filament, which turns reordering on for a whole table with `reorderableColumns()`, Oriel opts in per column. The bare name `reorderable()` is free here because Oriel has no row reordering feature for it to collide with.

### A global default

An application that prefers every column reorderable can flip the default once, through the ADR-0013 `configureUsing` hook, rather than repeating `reorderable()` on every column. Register it in a service provider, and a per column `fixed()` still overrides it.

```php
public function boot(): void
{
    TextColumn::configureUsing(fn (TextColumn $column) => $column->reorderable());
}
```

With no configuration registered the default is fixed, so the wire and every fixture stay byte identical until an application opts in.

## What the reader sees

When at least one column is toggleable or reorderable, a manager button appears in the toolbar's trailing slot, beside the search and filter controls. Opening it lists the toggleable columns as checkboxes and offers a reset. Toggling a checkbox shows or hides that column immediately, and the menu stays open so a reader can adjust several at once. Reset returns the table to the order and visibility you declared and clears the reader's saved preference. A table with nothing toggleable and nothing reorderable shows no manager button at all.

Reordering happens on the header, not in the dropdown. Each reorderable header carries a grip the reader can drag, and every drag interaction has a keyboard equivalent so the capability is reachable without a mouse. Focus the grip and press space or enter to lift the column, move it with the left and right arrow keys, and press space or enter again to drop it, or escape to cancel and return it to where it started. Focus stays on the grip as the column moves, so the arrow keys keep working without reaching for it again, and the announced position counts among the reorderable columns, so it advances by one for each press even when the column hops over a fixed neighbour. Each step is announced through an assertive live region, so a screen reader reads the column name and its new position out loud as it moves.

## How the preference persists

The reader's order and visibility live in their browser's `localStorage`, keyed per table, not in the URL and not on the server. Table state that a link should reproduce, the sort, the search, the filters, and the page, stays in the query string as always. A personal chrome preference does not belong in a shared link, so it is deliberately excluded, and it survives a reload from the reader's own browser instead. The read is guarded for a missing `window`, so server side rendering falls back to the declared defaults, and reset clears the stored key.

Because the preference is the reader's alone, it never travels on the wire, and your table definition is the single source of the defaults every reader starts from.

Design rationale: [ADR-0025 Column manager](../adr/0025-column-manager.md), building on [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0013 Global configuration](../adr/0013-global-configuration.md), and [ADR-0024 Column display breadth](../adr/0024-column-display-breadth.md).

Related pages: [Columns](02-columns.md), [Getting started](01-getting-started.md), [Bulk actions](05-bulk-actions.md).
