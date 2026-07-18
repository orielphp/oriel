# Tags input

A tags input collects a small open list of short strings, such as skills or keywords, that the user builds up one at a time. The value that reaches form state and your server is always an array of strings.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->label('Skills')
```

The first argument to `make()` is the field `name`. It is the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together, so it should match the attribute you validate against.

## Setting a label

By default the field shows no label. Set one with `label()`.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->label('Skills')
```

## Adding placeholder text

`placeholder()` sets the prompt shown while the field is empty.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->placeholder('Add a skill')
```

## Adding helper text

`helperText()` renders a short line of guidance beneath the field.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->helperText('Press enter after each one.')
```

## Offering suggestions

`suggestions()` offers a set of candidate tags beneath the field, in addition to the user typing a tag of their own. Clicking a suggestion (or focusing it and pressing enter) adds it as a tag right away, clears the input, and leaves focus in the field, so no separator is ever typed. A suggestion already chosen drops off the list. Typing a tag and pressing enter or a comma still works as usual.

<!-- oriel:parity nodes/tags-input.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->label('Skills')
    ->placeholder('Add a skill')
    ->suggestions(['PHP', 'Vue', 'Laravel'])
```

## Setting initial tags

`default()` starts the field with an array of tags already added.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->default(['PHP', 'Laravel'])
```

When you omit `default()`, the field starts with no tags.

## Marking the field as required

`required()` renders an asterisk next to the label to signal that at least one tag is expected.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->required()
```

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](07-validation.md).

## Validating as the user chooses

`live()` validates the field the moment the user adds or removes a tag, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](07-validation.md).

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->required()
    ->live()
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->disabled()
```

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](01-getting-started.md), [Validation](07-validation.md), [Checkbox list](10-checkbox-list.md), [Key value](12-key-value.md).
