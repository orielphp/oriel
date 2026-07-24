# Columns

A column describes one field of a table row. Oriel ships three column types: `TextColumn`, which shows a value as text and can format and decorate it; `IconColumn`, which shows an icon per row; and `ImageColumn`, which shows an image per row. You pass columns to a table through `columns()`, and each one names the row key it reads.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
```

The argument to `make()` is the key the column reads from each row, following Filament where the make argument names the column's attribute. With a query source it is the model attribute; with a records source it is the array key.

## Setting a header label

`label()` sets the text shown in the column header. When you leave it unset the label is derived from the key at serialization using the exact Filament v5 column transform, sentence case with dashes and underscores as spaces (`email_verified_at` renders "Email verified at", `createdAt` renders "Created at"), so the wire always carries a label.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email address')
```

## Making a column sortable

`sortable()` lets the reader sort by the column from its header, and it is the whitelist entry that allows that column as a URL sort. A column you do not mark sortable renders a plain header and can never be sorted, even by a hand edited URL.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('name')
    ->label('Name')
    ->sortable()
```

## Formatting the value

Value formatting turns the raw cell value into the string the column displays. It is a single slot: `date()`, `dateTime()`, `numeric()`, and `formatStateUsing()` all write the same slot, so whichever you call last wins, matching Filament. Formatting is separate from decoration (see below): a badge, a color, or a tooltip never folds into the formatted string, it rides its own place on the wire, so the renderer can style a cell without parsing its text.

`date()` formats the value as a date using a PHP date format string, so a timestamp reads as a plain date. The formatting happens on the server as the table serializes, so the browser receives the finished string.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('published_at')
    ->label('Published')
    ->date('M j, Y')
```

`dateTime()` formats the value as a date and a time, for when the hour matters as well as the day.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Registered')
    ->dateTime('M j, Y H:i')
```

`numeric()` formats the value as a number. Pass the number of decimal places you want, and optionally a locale, and the value reads with the grouping and the decimals of that locale.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('balance')
    ->label('Balance')
    ->numeric(2)
```

`formatStateUsing()` formats the value with your own closure instead of a declarative formatter, for a display no built in formatter covers. It receives the raw `state`, the row's own `record` (a model on a query source, an array on a records source), and the `column` itself, resolved once per row as the table serializes. Because `date()`, `dateTime()`, and `numeric()` are built on `formatStateUsing()`, whichever formatter you call most recently on a column wins.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Registered')
    ->formatStateUsing(fn ($state) => $state->diffForHumans())
```

Because every formatter, including a closure one, runs on the server, the wire carries the finished display string and the renderer stays a plain display of text. Sorting still orders by the underlying value, since the query sorts the rows before their cells are formatted, so a date column sorts by the real timestamp rather than by the formatted text.

## Decorating a text column

Decoration is display that sits beside the value rather than transforming it. Each decoration accepts either a static value, which applies to every cell in the column, or a closure resolved per row with the same `state`, `record`, and `column` a formatter gets. A static decoration rides the column definition and the cell stays a plain string; a per record closure makes that column's cells carry the resolved decoration alongside the value.

`badge()` renders the value inside a pill, and `color()` colors it. The color names are the shared vocabulary (`primary`, `danger`, `gray`, `success`, `warning`, `info`), the same names an action uses, so a role that maps to a color reads consistently across the app.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('role')
    ->label('Role')
    ->badge()
    ->color(fn ($state) => $state === 'admin' ? 'success' : 'gray')
```

`alignment()` aligns the cell content, with `alignStart()`, `alignCenter()`, and `alignEnd()` as shorthands. Start is the default and is omitted from the wire.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('total')
    ->label('Total')
    ->numeric(2)
    ->alignEnd()
```

`alignment()` also accepts the `Alignment` enum, whose members mirror Filament (`Start`, `Left`, `Center`, `End`, `Right`, `Justify`, `Between`). A bare string and the matching enum case produce the identical wire value, so the enum is a typed convenience and a plain string still works. The renderer applies `start`, `center`, and `end` today; the other members ride the wire for a renderer that maps them. Colors stay plain strings rather than an enum, because a color vocabulary is open and renderer mapped where alignment is a small closed set.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Enums\Alignment;

TextColumn::make('total')
    ->label('Total')
    ->alignment(Alignment::End)
```

`limit()` truncates a long value to a character count with an ellipsis, and `wrap()` lets the content wrap onto more than one line. Truncation is applied in the renderer, so the full value stays on the wire for a tooltip and for honest sorting.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email')
    ->limit(30)
```

`tooltip()` adds a hover tooltip, shown through the native title attribute. A static string is the same for every row; a closure resolves the tooltip per row, which pairs well with `limit()` to reveal the full value on hover.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
    ->label('Email')
    ->limit(30)
    ->tooltip(fn ($state) => $state)
```

## Icon columns

`IconColumn` renders an icon per row. By default it is a boolean column: a truthy value renders a check icon in the success color and a falsy value a cross icon in the danger color, matching Filament's defaults. Every icon cell also carries an accessible label the renderer exposes to a screen reader, so the state is announced rather than conveyed by the icon alone. For a boolean column that label defaults to a localized Yes or No, resolved from the `oriel::tables.boolean_true` and `boolean_false` keys at serialization, so a non-English locale announces the state in its own language.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;

IconColumn::make('subscribed')
    ->label('Subscribed')
```

Override the boolean icons and colors with `trueIcon()`, `falseIcon()`, `trueColor()`, and `falseColor()`. To drive the icon and color from the row state instead of a boolean, pass a closure to `icon()` and `color()`; setting `icon()` switches the column out of boolean mode.

```php
use Oriel\Oriel\Schema\Columns\IconColumn;

IconColumn::make('status')
    ->label('Status')
    ->icon(fn ($state) => $state === 'active' ? 'circle-check' : 'circle-alert')
    ->color(fn ($state) => $state === 'active' ? 'success' : 'warning')
```

## Image columns

`ImageColumn` renders an image per row from a source the column reads (a URL or a data URI). `circular()` renders it in a circle and `size()` sets its dimensions. Alternative text is required by design, a deliberate divergence from Filament, which never emits it: the alt defaults to the column label so it is never empty, and `alt()` overrides it with a static string or a per record closure for meaningful text.

```php
use Oriel\Oriel\Schema\Columns\ImageColumn;

ImageColumn::make('avatar')
    ->label('Avatar')
    ->circular()
    ->alt(fn ($record) => $record->name)
```

## Icon names and the Heroicon divergence

An icon, whether a boolean default or an `icon()` result, travels on the wire as a lucide icon name, for example `circle-check` or `circle-x`. The renderer resolves the name through a curated registry of lucide components and renders nothing (with a development warning) for a name it does not know, so an unknown icon degrades rather than breaks. A host renderer registers its own names to extend the set.

This is a deliberate divergence from Filament, whose first party icon set is Heroicons, resolved through its own icon registry. Heroicons ships an outline and a solid variant of each icon; lucide ships a single stroke style, so the nearest lucide name is used (`circle-check` and `circle-x` for the boolean defaults) and the outline and solid distinction does not carry across. Any icon name you pass is a lucide name, not a Heroicon one.

## Notes

Design rationale: [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0017 Serialization-time closures](../adr/0017-serialization-time-closures.md), and [ADR-0024 Column display breadth](../adr/0024-column-display-breadth.md).

A reader can be given control over which columns show and in what order through the [column manager](06-column-manager.md), which layers the table's `reorderableColumns()` and the per column `toggleable()`, `toggledHiddenByDefault()`, and `fixed()` on top of the definitions here.

Related pages: [Tables getting started](01-getting-started.md), [Column manager](06-column-manager.md), [Rendering schemas](../03-rendering-schemas.md), [Closures](../13-closures.md).
