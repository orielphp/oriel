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

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md).

Related pages: [Grid](06-grid.md), [Section](02-section.md), [Forms getting started](../05-forms/01-getting-started.md).
