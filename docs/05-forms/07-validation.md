# Validation

Your application owns validation. An Oriel form submits like any Inertia request, so you validate it with a `FormRequest`, and the field options such as `required()` are display hints rather than rules. This keeps a single source of truth on the server, where it belongs.

## Writing the rules

Validate the submission with a `FormRequest` whose rule keys match the field names in your form. A field named `email` is validated by the `email` rule key, and any error is returned under that same key.

```php
use Illuminate\Foundation\Http\FormRequest;

class ContactFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'topic' => ['required', 'string', 'in:sales,support,feedback'],
            'message' => ['required', 'string', 'max:2000'],
            'subscribe' => ['boolean'],
        ];
    }
}
```

## Why required is a display hint

Calling `required()` on a field renders an asterisk, but it does not reject an empty submission on its own. The `required` rule in your `FormRequest` does that. Marking the field and adding the rule together keeps the visible hint and the enforced rule in agreement.

## Handling the submission

Type hint the `FormRequest` in your controller. If validation fails, Laravel redirects back with the errors, and the renderer shows each one beneath its field. If it passes, do the work and redirect back. To confirm success, flash a notification before redirecting.

```php
use App\Http\Requests\ContactFormRequest;
use Illuminate\Http\RedirectResponse;
use Oriel\Oriel\Notifications\Notification;

public function store(ContactFormRequest $request): RedirectResponse
{
    $request->validated();

    Notification::make()
        ->title('Message sent')
        ->body('Thanks! We will reply within a day.')
        ->success()
        ->send();

    return redirect()->route('contact');
}
```

Errors come back through Inertia's error bag keyed by field name, and because a field's `name` is also its rule key, no mapping is needed between the two. See [Notifications](../07-notifications.md) for the success message.

## Validating live

A field marked with `live()` validates while the user fills the form in, before they submit. This runs through Laravel Precognition, which is built into Inertia version 3, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. A precognitive request returns after validation and never reaches your controller body.

```php
use App\Http\Controllers\ContactController;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::post('contact', [ContactController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('contact.store');
```

Without this middleware the fields still submit and validate normally; they simply do not validate live as the user types.

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md).

Related pages: [Forms getting started](01-getting-started.md), [Notifications](../07-notifications.md), [Text input](02-text-input.md).
