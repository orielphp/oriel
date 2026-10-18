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

`columns()` lays the options out in the given number of columns rather than a single stacked list. As in Filament, they read down each column and then across, so the first half of the list is the first column. `gridDirection('row')` lays them across each row instead.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Enums\GridDirection;

CheckboxList::make('interests')
    ->options(['news' => 'News', 'offers' => 'Offers', 'updates' => 'Updates'])
    ->columns(2)
    ->gridDirection(GridDirection::Row)
```

## Describing each option

`descriptions()` draws a line under an option's label, keyed by option value. The checkbox is described by it, so a screen reader announces it with the label.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('channels')
    ->options(['mail' => 'Mail', 'sms' => 'SMS'])
    ->descriptions(['sms' => 'Text messages, charged at your carrier\'s rate'])
```

## Options from a relationship

`relationship()` offers a BelongsToMany's related records as the options, ordered by the title attribute unless the third argument orders them, ticks the ones the record holds, and syncs the relation when the form saves: the records unticked are detached and the ones ticked attached, `pivotData()` written on every row kept or added. The same query validates each submitted value, and a record it leaves out is neither detached nor attached. `getOptionLabelFromRecordUsing()` and `getOptionDescriptionFromRecordUsing()` read a label and a description off each record.

```php
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;

CheckboxList::make('technologies')
    ->relationship(titleAttribute: 'name')
    ->getOptionDescriptionFromRecordUsing(fn ($record): string => $record->summary)
    ->pivotData(['source' => 'onboarding'])
    ->columns(2)
```

A resource page fills and saves the relationship for you. An application page calls `$form->fillRelationships($record)` when it fills the form, and `$form->withoutRelationships($validated)` and `$form->saveRelationships($record, $validated)` when it saves, as for a [relationship select](04-select.md#saving-through-the-relationship). A disabled or hidden list keeps what the record has. `searchable()` and `bulkToggleable()` work over a relationship's records as over declared options, and draw even while the relation holds no records yet.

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

This is a visual indicator only. The rule that actually rejects an empty submission lives in your `FormRequest`. See [Validation](../forms/validation.mdx).

## Validating as the user chooses

`live()` validates the field the moment the user changes a selection, rather than waiting for submission. Live validation runs through Laravel Precognition, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. See [Validation](../forms/validation.mdx).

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

Both options need `options()` or `relationship()`. A search box that filters nothing and a select-all that selects nothing are refused when the field is built, rather than rendered as controls that do not work.

Design rationale: [ADR-0027 Form field wave](../adr/0027-form-field-wave.md), [ADR-0006 Choice fields](../adr/0006-choice-fields.md), [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), and [ADR-0109 The relationship sync](../adr/0109-the-relationship-sync.md).

Related pages: [Forms getting started](../forms/overview.mdx), [Validation](../forms/validation.mdx), [Radio](09-radio.md), [Tags input](11-tags-input.md).
