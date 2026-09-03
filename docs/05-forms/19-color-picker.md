# Color picker

A color picker collects a single color, such as a brand accent, as a string in whichever format you choose. It renders a text input alongside a swatch trigger that opens a picker panel.

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->label('Brand color')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->label('Brand color')
```

## Choosing a color format

By default the field reads and writes hex strings such as `#3b82f6`. `format()` picks a different one, or reach for the matching sugar setter: `hex()`, `hsl()`, `rgb()`, or `rgba()`.

<!-- oriel:parity nodes/color-picker.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->label('Brand color')
    ->rgba()
    ->default('rgba(15, 23, 42, 0.9)')
```

`format()` rejects anything outside `hex`, `hsl`, `rgb`, and `rgba` with an exception naming the legal set, so a typo fails at build time rather than reaching the renderer.

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->format('rgb')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->helperText('Used for buttons and links throughout the app.')
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a color is expected. The rule that rejects an empty submission lives in your `FormRequest`, which is also where this declaration lands when that request [composes the schema's rules](07-validation.md#composing-rules-from-the-schema). See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->required()
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\ColorPicker;

ColorPicker::make('brand_color')
    ->disabled()
```

Design rationale: ADR-0049 (leaf-field ride-along) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md). v5's `ColorPicker` has no `hsla()` sugar (re-verified against v5.7.5 source), so Oriel does not add one either.

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md).
