# Fieldset

A fieldset groups related fields inside a labelled border. It renders as a real `<fieldset>` with a `<legend>`, so the grouping is announced to assistive technology, and it lays its children out in two columns by default.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;

Fieldset::make('Address')
    ->schema([
        TextInput::make('street')->label('Street'),
        TextInput::make('city')->label('City'),
    ])
```

## Setting the label

Pass the label to `make()`, or set it later with `label()`. When you omit it, the fieldset renders as a plain bordered group.

```php
use Oriel\Oriel\Schema\Components\Fieldset;

Fieldset::make()
    ->label('Shipping address')
    ->schema([
        // ...
    ])
```

## Changing the columns

`columns()` overrides the two column default, with the same integer and breakpoint array shapes as a [Grid](06-grid.md), and children can span with `columnSpan()`.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;

Fieldset::make('Address')
    ->columns(3)
    ->schema([
        TextInput::make('street')->label('Street')->columnSpan(2),
        TextInput::make('city')->label('City'),
    ])
```

## Deferring the loading of content

`deferLoading()` withholds a fieldset's children until its placeholder scrolls into view; the fieldset keeps its labelled border, and only its schema is missing until the follow-up fills it. If the fetch fails, leaving and returning to the viewport tries again.

```php
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Text;

Fieldset::make('Totals')
    ->key('totals')
    ->deferLoading()
    ->schema([
        Text::make('Calculated once the page settles.'),
    ])
```

A deferred fieldset needs a `key()`, because the renderer asks for a deferred node's content by that key. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the full mechanism, the refusals, and how it compares with deferring a table.

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md) and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Grid](06-grid.md), [Section](02-section.md), [Forms getting started](../05-forms/01-getting-started.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
