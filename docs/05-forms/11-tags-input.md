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

`suggestions()` offers a set of candidate tags in a listbox anchored to the input, alongside the user typing a tag of their own. The list filters as you type. The arrow keys move a highlight through it and enter adds the highlighted suggestion; a plain enter or a comma adds whatever you typed as a free tag instead, so a value outside the list is never lost; and a pointer click adds one directly. However a suggestion is chosen, its pill appears at once, the input clears, and focus stays in the field so the next tag follows immediately. A suggestion already chosen drops off the list, and the list scrolls past roughly eight candidates rather than stretching the form.

<!-- oriel:parity nodes/tags-input.json -->
```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->label('Skills')
    ->placeholder('Add a skill')
    ->suggestions(['PHP', 'Vue', 'Laravel'])
```

## Showing suggestions before the user types

By default the listbox opens with the whole set of candidates as soon as the field is focused, so the options can be browsed without typing anything. Pass `false` to `showSuggestionsWhenEmpty()` to keep it closed until the user types at least one character, which suits a long list where showing every option up front is noise.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->suggestions(['PHP', 'Vue', 'Laravel'])
    ->showSuggestionsWhenEmpty(false)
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

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Validating as the user chooses

`live()` validates the field the moment the user adds or removes a tag, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->required()
    ->live(onBlur: true)
```

## Disabling the field

`disabled()` prevents interaction and stops the field from contributing a value.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;

TagsInput::make('skills')
    ->disabled()
```


## Storing tags as a delimited string

Oriel does not offer Filament's `separator()`, and this is a decision rather than a gap.

In Filament the tags are joined into one string on the way out and split again on the way in, both inside Livewire's own hydration cycle. Oriel has no equivalent step: the array the field holds is exactly what your controller receives, with nothing in between to transform it. Adding `separator()` would mean inventing a client-side transformation layer for one option.

The array is the canonical shape, and joining it is one line in your own code:

```php
// In your FormRequest or controller.
$project->update(['skills' => implode(',', $request->validated('skills'))]);
```

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md) and [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Checkbox list](10-checkbox-list.md), [Key value](12-key-value.md).
