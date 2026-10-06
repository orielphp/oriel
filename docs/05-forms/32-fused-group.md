# Fused group

A fused group draws several fields as one bordered control under one label and one error message, the way a city and a country read as one "Location". It is Filament's `FusedGroup`.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\FusedGroup;

FusedGroup::make([
    TextInput::make('city')->label('City')->placeholder('City'),
    Select::make('country')->label('Country')->placeholder('Country')->options([
        'lk' => 'Sri Lanka',
        'in' => 'India',
    ]),
])->label('Location');
```

The members stay ordinary fields. Each keeps its own name, its own rules and its own state, so the form posts `city` and `country` as it would without the group, and validation, Precognition and saving work unchanged.

## Which fields fit

A group joins fields that each draw one bordered box: a text input, a select, a date picker, a date time picker, a time picker or a color picker. Filament accepts anything and documents the first four as fusing best. Oriel refuses the rest when the group is built, naming the member, because a checkbox or a repeater inside one bordered control draws broken.

`FusedGroup::make([Checkbox::make('agree')])` throws an `InvalidArgumentException` saying the checkbox cannot be fused.

## Every member needs a label

A fused member draws no label of its own: the group draws one label above all of them. The member's `label()` is kept as its accessible name, visually hidden, so a screen reader announces "City" and "Country" and not two unnamed boxes. Filament leaves a fused member to its placeholder, which names nothing to assistive technology, so Oriel requires the label and throws when a member has none.

## One row per member, or a grid

By default each member has its own row, which is the best layout on a phone. `columns()` lays them side by side from a breakpoint up, and `columnSpan()` on a member sets its width, as in any [grid](../04-components/06-grid.md).

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\FusedGroup;

FusedGroup::make([
    TextInput::make('city')->label('City')->columnSpan(2),
    Select::make('postcode_area')->label('Area')->options(['n' => 'North', 's' => 'South']),
])
    ->label('Location')
    ->columns(3);
```

The rules between the members are drawn for any arrangement, including a last row that does not fill.

## Errors

When a member fails validation the group shows one message under it: the first failing member in the order the group lists them, and that member's first message. The failing member is marked invalid for assistive technology and points at the message, and the group itself is marked invalid. A member draws no message of its own.

## What a member keeps and loses

A member keeps its name, its rules, its `placeholder()`, its `disabled()` and its own control settings. It loses everything the group draws once for all of them: its visible label (kept hidden as its name), hint, helper text, error message, extra content positions and `extraFieldWrapperAttributes()`. Put chrome on the group.

Keyboard focus shows twice: the group's ring says the group has focus, and the focused member draws an outline inside it.

## Label chrome

`label()`, `hiddenLabel()` and `inlineLabel()` work as on a field. The group is required when any member is, which puts the mark on the group's label. The ten [extra content positions](27-field-chrome.md#extra-content-positions) (`aboveLabel()` through `belowErrorMessage()`) and `extraFieldWrapperAttributes()` are available as on a field.

`helperText()` is `belowContent()` with one text, as in Filament: the text is drawn under the group, above its error, and a closure that resolves to nothing draws nothing. The last of `helperText()` and `belowContent()` called wins.

An `inlineLabel()` set on a container above the group reaches the group's label and stops there: the members are frameless and have no label to move.

## What it does not offer

`disabled()` on the group disables every member and keeps the write from reaching them, as on any container. A member's own `disabled(false)` does not lift it.

`relationship()` works as on a [fieldset](../04-components/07-fieldset.md): the members are one related record's, reached through a `HasOne`, `MorphOne` or `BelongsTo` of the form's record.
