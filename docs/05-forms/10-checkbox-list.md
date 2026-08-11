# Checkbox list

A checkbox list presents a fixed list of options as checkboxes and lets the user pick any number of them. The value that reaches form state and your server is always an array of the selected option values.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->label('Interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Defining the options

Pass an associative array of value to label to `options()`, exactly as you would for [Select](04-select.md). `options()` accepts the same shapes there: an associative map of value to label, a plain list of scalars whose entries serve as both value and label, an explicit list of `['value' => ..., 'label' => ...]` pairs when a value must keep a specific numeric or string type, or a closure returning any of those shapes. See [Select](04-select.md) for a full rundown of each shape.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
```

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->label('Interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
    ->helperText('Pick as many as apply.')
```

## Laying the options out in columns

`columns()` lays the options out in a responsive grid with the given number of columns, rather than a single stacked list.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
    ->columns(2)
```

## Setting the initial selections

`default()` pre-selects any number of options before the user interacts with the field, an array of option values.

<!-- oriel:parity nodes/checkbox-list.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->label('Interests')
    ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
    ->columns(2)
    ->default(['news'])
```

When you omit `default()`, the field starts with nothing selected.

## Marking the field as required

`required()` renders an asterisk next to the label to signal that a selection is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

## Validating as the user chooses

`live()` validates the field the moment the user changes a selection, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers'])
    ->disabled()
```


## Letting the user search the options

`searchable()` puts a filter box above the options. The filtering happens entirely in the browser over the options already on the page, so it makes no request and works on a list of any size you were willing to render.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->label('Interests')
    ->options(['php' => 'PHP', 'vue' => 'Vue', 'rust' => 'Rust'])
    ->searchable()
```

## Selecting every option at once

`bulkToggleable()` adds a select-all and a deselect-all control above the options.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('interests')
    ->label('Interests')
    ->options(['php' => 'PHP', 'vue' => 'Vue', 'rust' => 'Rust'])
    ->searchable()
    ->bulkToggleable()
```

**Select-all applies to what the user can currently see.** With a search active it selects the matching options only, and it leaves anything already selected but hidden by the filter alone. Deselect-all works the same way in reverse, and neither touches a disabled option. This is Filament's behaviour too, and it is the behaviour to expect when you read the submitted value: after searching for "PHP" and pressing select-all, only PHP is added.

Both options need `options()`. A search box that filters nothing and a select-all that selects nothing are refused when the field is built, rather than rendered as controls that do not work.

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md), [ADR-0006 Choice fields](../adr/0006-choice-fields.md), and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md), [Radio](09-radio.md), [Tags input](11-tags-input.md).
