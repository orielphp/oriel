# Responsive tables

A table that reads well at 1280 pixels rarely reads well at 390. These methods let one table answer both: a column can leave the screen at a breakpoint, a row can stack into labelled pairs on a phone, and a list of records can arrange itself into a grid of cards.

## Hiding a column at a breakpoint

You may hide a column from a breakpoint upward with `hiddenFrom()`, or until a breakpoint with `visibleFrom()`. The breakpoints are Tailwind's defaults: `sm` at 640 pixels, `md` at 768, `lg` at 1024, `xl` at 1280 and `2xl` at 1536.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name')->searchable()->sortable(),
        TextColumn::make('email')->label('Email')->visibleFrom('md'),
        TextColumn::make('joined')->label('Joined')->visibleFrom('lg'),
    ])
    ->records([['_key' => '1', 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'joined' => '2026-03-02']]);
```

On a phone this table draws a name. At `md` the email arrives, and at `lg` the joined date does. `hiddenFrom('md')` is the other way round: the column is there on a phone and gone from `md` up, which suits a compact summary that a wider table replaces with detail.

Both methods accept a closure and `null`, and any value other than the five breakpoints is refused, where Filament would accept it and hide nothing. A column that is set to leave before it arrives, such as `visibleFrom('xl')` with `hiddenFrom('md')`, is never drawn.

### What the screen does not change

The screen is the reader's, and the server never sees it. So a column that is off the screen is still on the table for everything the server decides: it can be sorted by, searched, summarized and exported, and the sort the reader picked from a wider screen stays applied after the screen narrows. This is the difference from `hidden()`, which is you saying the table has no such column on this request, and which takes the column out of all of that.

A column search that the screen has taken off keeps narrowing the rows, so its input comes back above the table for as long as it carries a term, where the reader can see it and clear it.

The row's link follows the screen. When the first text column is off the screen, the link moves to the next column that is drawn, so a row is never left with a link on a cell nobody can see.

The column manager is the reader's own choice, and the screen wins over it. A column the reader switched on that the screen has taken off stays off until the screen returns, and the manager keeps listing it. What the reader chose is stored and saved in a view as before. What the screen did is not stored and not saved, since a saved view travels to another reader on another screen.

Layout columns carry both methods too, on a column inside a container or on the container itself, and a container that hides takes everything under it.

## Stacking rows on a phone

`stackedOnMobile()` turns every row into a block of label and value pairs below the `sm` breakpoint, and leaves the table alone from `sm` up. The header row has nowhere to go on a phone, so its two controls, the select all checkbox and the sort choice, move into a block above the rows.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('orders')
    ->stackedOnMobile()
    ->columns([
        TextColumn::make('number')->label('Order')->sortable(),
        TextColumn::make('customer')->label('Customer'),
        TextColumn::make('total')->label('Total'),
    ])
    ->records([['_key' => '1', 'number' => '#1042', 'customer' => 'Grace Hopper', 'total' => '$120.00']]);
```

It combines with `hiddenFrom()` and `visibleFrom()`: a stacked row shows the pairs for the columns the screen leaves. Summary rows stack too, each total under the label of its column, and a group header becomes a row of its checkbox and its title.

A table that declares layout columns is already a list of blocks, so `stackedOnMobile()` there is refused, where Filament accepts it and changes nothing.

## A grid of cards

`contentGrid()` arranges the records of a table that declares layout columns as cards in a grid, in place of a divided list. It takes the same breakpoint to column count map as `Grid`, from 1 to 12 columns.

```php
use Oriel\Oriel\Schema\Columns\Layout\Stack;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->contentGrid(['md' => 2, 'xl' => 3])
    ->columns([
        Stack::make([
            TextColumn::make('name')->label('Project')->weight('bold'),
            TextColumn::make('owner')->label('Owner'),
        ]),
    ])
    ->records([['_key' => '1', 'name' => 'Apollo', 'owner' => 'Ada Lovelace']]);
```

One column below `md`, two from `md`, three from `xl`. A bare count applies from `lg` upward, as it does for `Grid`. On a table with no layout columns there is no record list to arrange, so the call is refused, where Filament accepts it and changes nothing.

Design rationale: [ADR-0126 The responsive table](../adr/0126-the-responsive-table.md). Related pages: [Columns](../tables/columns/overview.mdx), [Column manager](06-column-manager.md), [Layout columns](08-layout-columns.md), [Saved views](12-saved-views.md), [The wire protocol](../advanced/wire-protocol.mdx).
