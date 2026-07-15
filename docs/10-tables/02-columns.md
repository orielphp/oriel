# Columns

A column describes one field of a table row. In this release every column is a `TextColumn`, which shows its value as text and, when you ask, formats it as a date or a number. You pass columns to a table through `columns()`, and each one names the row key it reads.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('email')
```

The argument to `make()` is the key the column reads from each row, following Filament where the make argument names the column's attribute. With a query source it is the model attribute; with a records source it is the array key.

## Setting a header label

`label()` sets the text shown in the column header. When you leave it unset the renderer falls back to the column key.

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

## Formatting a date

`date()` formats the value as a date using a PHP date format string, so a timestamp reads as a plain date. The formatting happens on the server as the table serializes, so the browser receives the finished string.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('published_at')
    ->label('Published')
    ->date('M j, Y')
```

## Formatting a date and time

`dateTime()` formats the value as a date and a time, for when the hour matters as well as the day.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('created_at')
    ->label('Registered')
    ->dateTime('M j, Y H:i')
```

## Formatting a number

`numeric()` formats the value as a number. Pass the number of decimal places you want, and optionally a locale, and the value reads with the grouping and the decimals of that locale.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;

TextColumn::make('balance')
    ->label('Balance')
    ->numeric(2)
```

Because every formatter runs on the server, the wire carries the finished display string and the renderer stays a plain display of text. Sorting still orders by the underlying value, since the query sorts the rows before their cells are formatted, so a date column sorts by the real timestamp rather than by the formatted text.

Design rationale: [ADR-0011 Tables](../adr/0011-tables.md).

Related pages: [Tables getting started](01-getting-started.md), [Rendering schemas](../03-rendering-schemas.md).
