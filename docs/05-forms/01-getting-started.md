# Forms

A form collects input and submits it to one of your routes. You build the form and its fields in PHP, and the renderer wires them to an Inertia submission, so you write no client side form code.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('contact.store', absolute: false))
    ->submitLabel('Send message')
    ->schema([
        TextInput::make('name')->label('Your name')->required(),
        TextInput::make('email')->label('Email address')->required(),
    ])
```

The first argument to `make()` is the submit URL. Passing `absolute: false` to `route()` emits a relative path, which is what the renderer submits to.

## Adding fields

Pass the form's fields to `schema()`. Each field carries a `name` that becomes the key for its value, its validation rule, and any error returned for it. Fields may sit directly in the form or nest inside layout components; the renderer finds every field in the form's subtree.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('contact.store', absolute: false))
    ->schema([
        TextInput::make('name')->label('Your name')->required(),
        Select::make('topic')
            ->label('Topic')
            ->options(['sales' => 'Sales', 'support' => 'Support'])
            ->required(),
        Textarea::make('message')->label('Message')->rows(6)->required(),
    ])
```

The available fields are [Text input](02-text-input.md), [Textarea](03-textarea.md), [Select](04-select.md), [Morph-to select](29-morph-to-select.md), [Checkbox](05-checkbox.md), [Toggle](06-toggle.md), [Date picker](08-date-picker.md), [Radio](09-radio.md), [Toggle buttons](28-toggle-buttons.md), [Checkbox list](10-checkbox-list.md), [Tags input](11-tags-input.md), [Key value](12-key-value.md), [File upload](13-file-upload.md), [Repeater](14-repeater.md), [Date-time picker](17-date-time-picker.md), [Time picker](18-time-picker.md), [Color picker](19-color-picker.md), [Hidden](20-hidden.md), [Slider](31-slider.md), and [Markdown editor](21-markdown-editor.md).

## Labeling the submit button

`submitLabel()` sets the text on the button that submits the form. The renderer generates the button for you, so it is never a field in the schema. When you omit it, the button reads "Submit".

```php
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('contact.store', absolute: false))
    ->submitLabel('Send message')
    ->schema([
        // ...
    ])
```

## Setting the request method

`method()` sets the HTTP method used to submit, one of `post`, `put`, `patch`, or `delete`. When you omit it, the form submits with `post`.

```php
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('profile.update', absolute: false))
    ->method('put')
    ->schema([
        // ...
    ])
```

## Clearing the form after a successful submit

By default the form keeps the submitted values after a successful submit, which suits an edit form whose values are refreshed from the server. Call `resetOnSuccess()` to instead restore the fields to their initial defaults, which suits a create form the user fills in repeatedly.

```php
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('contact.store', absolute: false))
    ->resetOnSuccess()
    ->schema([
        // ...
    ])
```

## Identifying the form

`id()` sets a stable identifier on the form element, which is useful when a page has more than one form or when you target the form from a test.

```php
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('newsletter.store', absolute: false))
    ->id('newsletter')
    ->schema([
        // ...
    ])
```

## Handling the submission

A form submits to your route like any Inertia request. Validate the input with a `FormRequest`, do the work, and redirect back. To confirm success, flash a notification before you redirect. Both are covered in [Validation](07-validation.md) and [Notifications](../07-notifications.md).

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Validation](07-validation.md), [Notifications](../07-notifications.md), [Text input](02-text-input.md).
