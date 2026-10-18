# Key value

A key value field collects an open set of custom named pairs, such as metadata or extra attributes, that the user builds up as rows. The value that reaches form state and your server is always an object, an associative map of string to string.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->label('Metadata')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->label('Metadata')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->helperText('Add any extra attributes for this record.')
```

## Labeling the key and value columns

`keyLabel()` and `valueLabel()` set the column headings shown above the key and value inputs. When you omit them, they fall back to a localized default.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->keyLabel('Property')
    ->valueLabel('Detail')
```

## Labeling the add row button

`addActionLabel()` sets the text on the button that adds a new row. It also falls back to a localized default when you omit it.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->addActionLabel('Add property')
```

## Making rows reorderable

`reorderable()` lets the user drag a row, or move it with the keyboard, to change the order of the pairs.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->reorderable()
```

## Setting the initial pairs

`default()` starts the field with an associative map of pairs already added.

<!-- oriel:parity nodes/key-value.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->label('Metadata')
    ->keyLabel('Property')
    ->valueLabel('Detail')
    ->addActionLabel('Add property')
    ->reorderable()
    ->default(['role' => 'admin'])
```

When you omit `default()`, the field starts with no rows.

## Preventing duplicate keys

A key can appear only once. If the user types a key that already exists in another row, the field blocks it rather than letting the submission carry two rows for the same key. Only that offending row is marked: its key input alone shows the invalid treatment and the duplicate message sits inline beneath it, while the other rows and the rest of the field stay normal. This check runs entirely in the browser, so nothing needs to be configured on the builder for it.

## Validating as the user edits

`live()` validates the field through Laravel Precognition as the user edits a row, rather than waiting for submission. On a compound field this checks the field's parent level rules, such as an array shape or a maximum number of pairs, while the per item rules run on the full submit. The route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->live(onBlur: true)
```

## Marking the field as required

`required()` renders an asterisk next to the label to signal that at least one pair is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('metadata')
    ->disabled()
```


## Locking the rows

Four options control what the user may change. Each permits the action by default.

```php
use Oriel\Oriel\Schema\Components\Fields\KeyValue;

KeyValue::make('limits')
    ->label('Limits')
    ->keyLabel('Setting')
    ->valueLabel('Value')
    ->editableKeys(false)
    ->addable(false)
    ->deletable(false)
```

That combination turns the field into a fixed form over a shape your application owns: the user edits the values and nothing else. `editableValues(false)` is the mirror image, and locking both makes the field read-only.

A locked key renders as a read-only input rather than a disabled one. A disabled input leaves the tab order, so someone moving through the form with a keyboard would skip every key and hear a column of values with nothing naming them. Read-only refuses the edit just as firmly and keeps the key announced.

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Tags input](11-tags-input.md), [Checkbox list](10-checkbox-list.md).
