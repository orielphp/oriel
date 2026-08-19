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

## When an error clears

A message is a verdict on the value that was submitted, so it is retired the moment that value changes. Editing a field clears the field's own message and its invalid styling immediately, without waiting for a request, and it clears any child messages the field aggregates (a `sources.1` under a `sources` tags input, for example). It clears nothing else: a field the reader has not touched keeps its message, and an array-level message on a repeater or a builder (`max:6`) stays until the next response answers it, because the whole array is what that verdict was about.

Nothing brings a retired message back. If the field is `live()`, its next Precognition round trip may report the same failure again, and a full submit may too, but that is a fresh verdict on the new value rather than the old one reappearing.

## Validating live

A field marked with `live()` validates while the user fills the form in, before they submit. `live()` reacts on every keystroke, `live(onBlur: true)` when the field loses focus, and `live(debounce: 500)` once typing pauses; for validation the last two are usually kinder, since a message will not appear halfway through an email address. The same setting also drives [Reactivity](16-reactivity.md). This runs through Laravel Precognition, which is built into Inertia version 3, so the route that receives the form needs the `HandlePrecognitiveRequests` middleware. A precognitive request returns after validation and never reaches your controller body.

```php
use App\Http\Controllers\ContactController;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::post('contact', [ContactController::class, 'store'])
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('contact.store');
```

Without this middleware the fields still submit and validate normally; they simply do not validate live as the user types.

## Validating compound fields

An array or object field, [Checkbox list](10-checkbox-list.md), [Tags input](11-tags-input.md), or [Key value](12-key-value.md), produces both a parent error key such as `skills` and dotted child keys such as `skills.1` or `metadata.role` once a `FormRequest` rule targets its items with Laravel's wildcard and nested rule syntax. The renderer aggregates every matching child error under the one field, so a rejected item still surfaces next to the field the user is looking at rather than at a path with no field to attach to. Highlighting which specific item failed is deferred; the field shows that something in it is wrong, not which row or entry. This paragraph named all three compound fields from the day it was written, and until 2026-08-19 only two of them did it: the checkbox list adapter read the field's own scalar error instead of the aggregated fold, so a dotted `interests.1` never reached the field at all. The sentence was a contract the code did not keep, and it went unnoticed because the tags input and key value both had aggregation tests and the checkbox list had none.

```php
use Illuminate\Foundation\Http\FormRequest;

class ProfileFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'skills' => ['array', 'max:5'],
            'skills.*' => ['string', 'distinct', 'max:30'],
            'interests' => ['array'],
            'interests.*' => ['in:news,offers'],
            'metadata' => ['array'],
            'metadata.*' => ['string'],
        ];
    }
}
```

Marking a compound field ([Checkbox list](10-checkbox-list.md), [Tags input](11-tags-input.md), or [Key value](12-key-value.md)) as `live()` validates only that field's parent level rules, such as `array` and `max:5` on `skills` above, through Precognition, because Precognition scopes a live check to the named key it was asked about. The child level rules, such as `skills.*` being `distinct`, only run once the form is fully submitted.

## Per-item errors in a repeater

A [Repeater](14-repeater.md) is where a child-level failure has somewhere specific to go. Write ordinary wildcard rules and Laravel reports each failing row under the position it was submitted at:

```php
public function rules(): array
{
    return [
        'line_items' => ['required', 'array', 'min:1'],
        'line_items.*.description' => ['required', 'string'],
    ];
}
```

A failure on the second row comes back keyed `line_items.1.description`, and the field draws it on that row rather than aggregating it under the whole field. That is the difference from the compound fields above, which have no per-item surface to draw on and so fold every child failure under one message.

The position in the key is the position at SUBMIT time, which matters because the reader can move rows afterwards. The field keeps a private identity per row and remembers where each one was when the request left, so a message stays with its row through a reorder, a duplicate, or a deletion above it. Deleting the row a message belongs to moves the message to the field, saying so. A row added after the failed submit carries no errors, because it was never sent.

Two things to know when reading a 422 body directly. The bag is ordered by RULE rather than by row, so every `description` failure precedes any `unit` failure whichever rows they came from. And an array-level failure is keyed by the field's own name (`line_items`), never under a row.

Inside a wizard step, a repeater needs its row patterns sent explicitly; the field's name alone validates none of the rows. [Repeater](14-repeater.md#inside-a-wizard-step) has the exact list and the reason.

When the array is heterogeneous, rows of different shapes chosen from a set of types rather than one fixed shape, a flat wildcard rule cannot express "these fields when the type is X, those fields when the type is Y". [Builder](15-builder.md#the-validation-pattern) covers the `Rule::forEach` pattern that does, including a trap worth knowing before you reach for `sometimes()` instead.

## Validating an upload

A [File upload](13-file-upload.md) is the one field whose value is not what the reader chose. The reader chooses a file; the field's value is a token your own upload endpoint issued after storing it. So the two validations sit in two places, and they check different things: your endpoint validates the FILE before storing it, and your `FormRequest` validates the TOKEN with the shipped `SignedUpload` rule.

```php
use Oriel\Oriel\Uploads\Rules\SignedUpload;

public function rules(): array
{
    return [
        'brief_path' => ['nullable', new SignedUpload],
        'attachments' => ['array', 'max:3'],
        'attachments.*' => [new SignedUpload],
    ];
}
```

Writing `file` or `mimes` on the form's own key fails on every submit, because the submitted value is a string. The upload page covers the endpoint, the claim step, and the cleanup.

## Errors in hidden tabs

A form may never hide a validation failure. That is a contract, not a nicety: a user who submits a long form, sees it refuse to save, and finds no error anywhere on screen has no way forward.

Two layout components can conceal part of a form. [Tabs](../04-components/08-tabs.md) shows one panel at a time, and a collapsed [Section](../04-components/02-section.md) folds its content away. Both handle a failed submit the same way.

When a submit returns errors, the container looks at which of its own fields failed and then:

- activates the first tab containing an error, or expands the collapsed section containing one, so the failure is on screen; and
- marks every tab that contains an error, not only the one it activated, so a second failure elsewhere is visible immediately rather than surfacing after you fix the first and submit again.

Compound fields are matched by the same rules described above, so a failure keyed `skills.1` reveals the tab holding the `skills` field. A field that failed inside a tab you never opened is therefore still found.

```php
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tabs::make('Profile sections')
    ->tabs([
        Tab::make('Identity')
            ->schema([
                TextInput::make('name')->label('Name')->required(),
            ]),
        // A failure here reveals and marks this tab even though it is not the
        // one that opens first.
        Tab::make('Expertise')
            ->schema([
                TagsInput::make('skills')->label('Skills'),
            ]),
    ])
```

Revealing happens when the set of failing regions changes, which means a submit or a live validation result. It does not happen on every render, so if you deliberately switch to another tab after a failed submit to check something, you stay where you put yourself. The markers remain until the errors clear.

The marker is an icon plus text that assistive technology announces through the tab's description, never colour on its own. Nothing about any of this travels on the wire: the error bag is already on the client by the time a submit has failed, so this is entirely the renderer's work.

## Validating one step of a wizard

A [Wizard](../04-components/10-wizard.md) gates each step on the step in front of the reader, and it does that through this same `FormRequest` rather than through anything new. Next sends a Precognition validate-only request to the form's own action, Laravel strips every rule outside that step, and a clean step comes back `204` while a dirty one comes back `422` with only that step's errors. Your controller body never runs, and the rules that gate a step are literally the rules that run on the final submit.

Two consequences are worth knowing when you write the rules. A rule outside the scope is never registered on the validator, so it costs no query and runs no closure. And a rule that spans two steps belongs on the **later** field: the validator sees the whole payload, so `different:contact_email` on a step-three field resolves against step one's value, whereas the same rule written on step one would be checked while the field it names is still empty.

The wizard page covers the rest, including the dotted-key patterns a step sends for a compound field and what happens when the check itself cannot be made.

A field that a condition has HIDDEN is a third way a form can conceal something, and unlike a tab or a collapsed section it cannot be revealed, because neither the field nor its container is there. [Reactivity](16-reactivity.md#validating-a-conditional-field) has the pattern that keeps the promise above in that case.

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), [ADR-0032 Layout completion](../adr/0032-layout-completion.md), [ADR-0041 Wizard and multi-step actions](../adr/0041-wizard-and-multi-step-actions.md), and [ADR-0048 Field conditionality and reactive state](../adr/0048-field-conditionality-and-reactive-state.md).

Related pages: [Forms getting started](01-getting-started.md), [Tabs](../04-components/08-tabs.md), [Wizard](../04-components/10-wizard.md), [Notifications](../07-notifications.md), [Text input](02-text-input.md).
