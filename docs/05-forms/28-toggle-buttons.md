# Toggle buttons

A segmented control: the same option list a [Radio](09-radio.md) or a [Checkbox list](10-checkbox-list.md) offers, drawn as a row of buttons. Use it where the choices are few and short enough to read at a glance, and where the choice itself is worth giving visual weight.

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('status')
    ->label('Status')
    ->options(['draft' => 'Draft', 'reviewing' => 'In review', 'published' => 'Published'])
```

The first argument to `make()` is the field `name`, the single key that ties the value in form state, the rule key in your `FormRequest`, and the Inertia error bag entry together.

## What it is, underneath

Buttons are what you see. What the browser and a screen reader get is an ordinary group of native inputs: radios under a `radiogroup` when the field takes one value, checkboxes under a plain group when it takes several. Each button is the `label` for its own input, so clicking it, focusing it with Tab, and moving between options with the arrow keys all behave the way they do in any other radio group, with no emulation in between.

That matters for more than tidiness. A row of independent toggle buttons and a mutually exclusive choice sound completely different to someone listening to the page, and this field is the second kind. Filament renders it the same way, for the same reason.

## One value or several

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('channels')
    ->label('Notify me on')
    ->options(['email' => 'Email', 'sms' => 'SMS', 'push' => 'Push'])
    ->multiple()
    ->default(['email'])
```

`multiple()` makes the value a list, the way it does on a [Select](04-select.md). The default takes the matching shape: a scalar for a single choice, a list for several.

## Colours, icons and tooltips

These are three parallel maps keyed by option value, not extra keys inside the option list, which is Filament's own shape:

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('status')
    ->options(['draft' => 'Draft', 'reviewing' => 'In review', 'published' => 'Published'])
    ->colors(['reviewing' => 'warning', 'published' => 'success'])
    ->icons(['published' => 'circle-check'])
    ->tooltips(['published' => 'Anyone with the link can read it.'])
```

A colour is what SELECTION looks like. An option that is not chosen draws as an outline button whatever colour it declares, because a row where every button wears its own colour tells you nothing about which one is active. Colour names come from the shared palette, and an unknown one draws the default surface with a warning in the development build rather than an unstyled button.

Icon names come from the renderer's curated registry, the same one every other icon uses. An option with no icon simply has none.

A tooltip changes one behaviour as well as adding one: an option that is disabled AND carries a tooltip keeps its control enabled and says it is disabled through `aria-disabled` instead. A disabled element cannot show a tooltip, so disabling it outright would hide the explanation for the disabling. Filament makes the same trade.

## Layout

Three shapes, and they are alternatives rather than layers.

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('status')
    ->options(['draft' => 'Draft', 'published' => 'Published'])
    ->grouped()
```

`grouped()` joins the buttons into one segmented bar with shared edges. `inline()` lays them out as a wrapping row of separate buttons. Neither uses `columns()`, which lays the buttons out in that many columns and is the default shape. The buttons fill down each column before the next, as in Filament; `gridDirection('row')` fills across each row instead.

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;
use Oriel\Oriel\Schema\Enums\GridDirection;

ToggleButtons::make('channels')
    ->options(['email' => 'Email', 'sms' => 'SMS', 'push' => 'Push'])
    ->multiple()
    ->columns(3)
    ->gridDirection(GridDirection::Row)
    ->fullWidth()
    ->size('lg')
```

A button is as wide as its word, and a word longer than its column is cut to fit. `fullWidth()` stretches each button to its column, the inline row's buttons to fill the row, and a joined bar to the field's width. `size()` takes Filament's five sizes, `xs`, `sm`, `md` (the default), `lg` and `xl`, and the icon shrinks at `xs` and `sm`, as in Filament. A size outside the five is refused, where Filament would paint it as a CSS class.

`hiddenButtonLabels()` drops the visible word and leaves the icon to carry the button. The word is still the button's accessible name, so this is a visual suppression rather than a removal; pair it with `icons()` or the buttons will be blank.

## Yes and no

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('published')
    ->label('Published')
    ->boolean()
```

`boolean()` is sugar over the three setters above: it seeds the integer pair 1 and 0 with the localized Yes and No, a success and a danger colour, and a check and a cross. Call `colors()` or `icons()` afterwards to override any of it. Pair it with a `boolean` rule in your `FormRequest`, which accepts 1 and 0.

`boolean()` with `multiple()` is refused at construction: the two values are mutually exclusive, so a multi-select over them cannot mean anything.

## Validation

The declared option values become an implicit `in` rule your `FormRequest` composes, exactly as they do on a Radio or a Checkbox list, so a value nobody was offered is rejected without you writing the list twice. Under `multiple()` that rule moves to `channels.*`, because it is about each chosen value rather than about the array.

```php
use Oriel\Oriel\Schema\Components\Fields\ToggleButtons;

ToggleButtons::make('status')
    ->options(['draft' => 'Draft', 'published' => 'Published'])
    ->required()
    ->rules(['string'])
```

## What is not here

`disableOptionWhen()` is absent. Filament shares it across four option fields and Oriel implements it on none, so it belongs to one change across all of them rather than to this field alone.

`fixIndistinctState()` and `disableOptionsWhenSelectedInSiblingRepeaterItems()` are absent. Both begin by calling a `distinct()` that Oriel does not have, so they are blocked on a missing piece rather than expensive in themselves.

Design rationale: [ADR-0091 The segmented choice field](../adr/0091-the-segmented-choice-field.md), [ADR-0006 Choice fields](../adr/0006-choice-fields.md), and [ADR-0073 Validation composition](../adr/0073-validation-composition.md).

Related pages: [Radio](09-radio.md), [Checkbox list](10-checkbox-list.md), [Select](04-select.md), [Validation](../forms/validation.mdx).
