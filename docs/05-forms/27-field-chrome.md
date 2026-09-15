# Field chrome: hints and extra content

Every field draws the same furniture around its control: a label, an optional helper text, an error message when validation fails. Two things let you add to that furniture without writing a custom field type.

`hint()` and `hintIcon()` put short text and a help icon at the trailing edge of the label row. The ten **extra content positions** let you drop whole schema components at named points around the label, the control and the error message.

Both are available on every field type, because both live on the shared `Field` base.

## Hints

A hint is short text opposite the label. It is the right place for a one word qualifier ("Optional", "Read only", "Beta") that a reader should see before they decide whether to fill the field in.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('vat_number')
    ->label('VAT number')
    ->hint('Optional');
```

`hintIcon()` adds a small icon beside the hint, with the text it announces as its second argument.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('vat_number')
    ->label('VAT number')
    ->hint('Optional')
    ->hintIcon('circle-question-mark', 'We show this on invoices only.');
```

The second argument is not decoration. It is the icon's accessible name as well as its hover tooltip, so a reader who cannot see the icon is still told what it says. An icon declared without one is treated as decorative and hidden from assistive technology rather than announced as an unnamed graphic.

`hintColor()` tints the hint from the shared colour vocabulary.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('api_key')
    ->label('API key')
    ->hint('Rotate every 90 days')
    ->hintColor('warning');
```

The icon name comes from the renderer's icon registry, the same registry `IconColumn` and `Stat` draw from. `circle-question-mark` ships registered because a help icon is the commonest hint there is. A host adds its own with `registerIcons()`.

## Extra content positions

A position takes an array of components and renders them at a named point. A field offers ten.

| Position | Where it renders |
| --- | --- |
| `aboveLabel()` | On its own line above the label |
| `beforeLabel()` | Inline, before the label text |
| `afterLabel()` | Inline, after the label text |
| `belowLabel()` | On its own line below the label |
| `aboveContent()` | Above the control |
| `beforeContent()` | Immediately before the control |
| `afterContent()` | Immediately after the control |
| `belowContent()` | Below the control |
| `aboveErrorMessage()` | Above the error message |
| `belowErrorMessage()` | Below the error message |

```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;

TextInput::make('vat_number')
    ->label('VAT number')
    ->afterLabel([Badge::make('EU only')])
    ->belowContent([Text::make('Two letters followed by up to twelve digits.')]);
```

Anything that is a schema component goes in a position, including an `Action`:

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('api_key')
    ->label('API key')
    ->afterLabel([
        Action::make('Regenerate')->action('/settings/api-key/regenerate'),
    ]);
```

## The same positions on an infolist entry

An entry offers eight of the ten. The two error message positions are absent because an entry displays a resolved value and has no error message for content to sit around.

```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Entries\TextEntry;

TextEntry::make('vat_number')
    ->label('VAT number')
    ->afterLabel([Badge::make('Verified')]);
```

## Hint or helper text?

They answer different questions and they sit in different places.

`helperText()` explains how to fill the field in and renders below the control, where a reader looks after they have started typing. A hint qualifies the field itself and renders beside the label, where a reader looks before they start. Use helper text for instructions and a hint for status.

Both can appear on the same field.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('slug')
    ->label('URL slug')
    ->hint('Auto-generated')
    ->helperText('Lowercase letters, numbers and hyphens only.');
```

## What a reader is told

The frame associates the helper text and the error message with the control through `aria-describedby`, so a screen reader announces the field, then what it wants, then what is wrong with it. You do not wire anything up for this to happen. It follows from declaring `helperText()` and from validation failing.
