# Forms and reactivity

`Oriel\Oriel\Schema\Components\Form::make()` takes the url it posts to. A resource builds its own, so configure the one `form()` receives.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make(route('accounts.store', absolute: false))
    ->schema([
        Select::make('type')
            ->options(['individual' => 'Individual', 'company' => 'Company'])
            ->required()
            ->live(),
        TextInput::make('company_name')
            ->required()
            ->visible(fn (Get $get): bool => $get('type') === 'company'),
    ]);
```

- A `live()` field, or a `Get` or `Set` closure, needs a page registered with `Page::route()`, a resource page, or `Form::reactive()` with your own route.
- A select with `relationship()` needs the form's `model()`, which a resource supplies.
- A route of your own that a `live()` field validates against runs `HandlePrecognitiveRequests`.
- Hidden components are left out of the node, so their values are not sent.
- Fields include `TextInput`, `Textarea`, `Select`, `Checkbox`, `Toggle`, `CheckboxList`, `Radio`, `DatePicker`, `DateTimePicker`, `FileUpload`, `RichEditor`, `MarkdownEditor`, `Repeater`, `Builder`, `KeyValue`, `TagsInput` and `ModalTableSelect` in `Schema\Components\Fields`.
- `FileUpload` posts to an application endpoint and submits a signed token. Read https://oriel.mintlify.site/forms/file-upload before wiring one.

Docs: https://oriel.mintlify.site/forms/overview, https://oriel.mintlify.site/forms/validation and https://oriel.mintlify.site/advanced/reactivity
