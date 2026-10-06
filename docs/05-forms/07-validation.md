# Validation

Your application owns validation. An Oriel form submits like any Inertia request, so you validate it with a `FormRequest`, and that request is the authority on what is valid. The schema is not a second authority, but it is a rules SOURCE the request can compose: field options such as `required()`, `rules()` and `dehydrated()` are declarations the request reads, spreads underneath its own, and overrides wherever the two disagree. One source of truth on the server, where it belongs, fed by the fields themselves.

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

## Composing rules from the schema

Written out by hand, the rules above repeat what the form already says. They do not have to. Extend `SchemaFormRequest`, name the form in `schema()`, and put the request's own word in `ownRules()`, `ownAttributes()` and `ownMessages()`.

```php
use Oriel\Oriel\Http\SchemaFormRequest;
use Oriel\Oriel\Schema\Components\Form;

class AccountRequest extends SchemaFormRequest
{
    protected function schema(): Form
    {
        return AccountPage::accountForm();
    }

    protected function ownRules(): array
    {
        return [
            'type' => ['required', 'in:individual,company'],
        ];
    }
}
```

A request that has a parent class it needs to keep uses the trait directly instead, `Oriel\Oriel\Http\Concerns\ComposesSchemaValidation`; the chosen base class is the only difference between the two. Either way, do not declare `rules()`, `attributes()` or `messages()` on the request itself. A class method overrides the trait's, so composition would disappear without a word. The three `own*()` hooks are where the request speaks.

The merge is a plain spread, by key: the derived map underneath, the request's own on top. A key the request declares REPLACES the derived entry for that key, whole, and it does so even when the request is wrong, because nothing checks its word against the schema's. That is what keeps one authority rather than two negotiating parties, and it keeps the last word visible in the request's own code.

Build the form in `schema()` exactly as the page or the resource builds it; the action URL is irrelevant there. The posted body is pushed into the form as state, so every condition and every rule resolver reads what the reader actually submitted, and the instance is consumed by that. Do not reuse it to render.

### What a field can declare

- `required()` marks the field and, under composition, is the source of its `required` rule. `required(false)` yields `nullable`, and a Closure is resolved on the server against the posted state.
- `rule()` adds one rule, `rules()` adds several sharing one condition and explodes a pipe-delimited string. Both take an optional second `condition` argument.
- `nestedRecursiveRule()` and `nestedRecursiveRules()` add rules for each VALUE of an array-valued field, emitted under `{name}.*`.
- `validationAttribute()` names the field in Laravel's messages. It defaults to the label with its first character lowercased, as Filament does, so "The company name field is required." reads as a sentence.
- `validationMessages()` takes custom messages keyed by RULE name (`['required' => 'Say who to bill.']`) and replaces the whole map.
- `dehydrated(false)` takes the field out of the submission altogether. See the exclusion below.
- `disabled()` does the same unless `dehydrated()` is also called, as in Filament, where `disabled()` stops the save. A field under a container with `disabled()` is not written either, and its own `disabled(false)` does not lift it.

### The order the rules are assembled in

This is Filament v5's own order, and it matters whenever two rules speak about the same value:

1. `required` or `nullable`, always first.
2. The shape rules: a repeater or a builder derives `array`, plus `min:`/`max:` from its `minItems()` and `maxItems()`.
3. The length rules: `min:`/`max:` from `minLength()` and `maxLength()`.
4. An `in` rule built from a closed static option list, and for a multi-valued field it goes under `{name}.*` rather than on the key. A field whose options come from a URL or a search callback whitelists nothing, because a partial list is not a closed one.
5. The rules the author declared, in declaration order.

A Closure in a rule slot is a RESOLVER rather than a rule: it is evaluated with the ordinary bag (`$get`, `$operation`, `$record`) and what it returns is the rule, one or a list. Returning `null` contributes nothing, which is how a rule can apply to one branch of a form only.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make('/account')->schema([
    Select::make('type')
        ->options(['individual' => 'Individual', 'company' => 'Company'])
        ->required(),
    TextInput::make('company_name')
        ->label('Company name')
        ->required(fn (Get $get): bool => $get('type') === 'company')
        ->maxLength(255)
        ->rules(['string'])
        ->validationMessages(['required' => 'Name the company.']),
    TextInput::make('password')
        ->label('Password')
        ->rules('string|min:12|confirmed'),
    TextInput::make('password_confirmation')
        ->label('Confirm password')
        ->dehydrated(false),
])
```

### What is excluded rather than validated

Five things derive an `exclude` rule instead of rules of their own: a field a condition has hidden, every field beneath a hidden container, a field marked `dehydrated(false)`, a `disabled()` field that does not call `dehydrated()`, and every field beneath a disabled container. An excluded key is dropped from `validated()` and every other rule on it is skipped, so a derived `required` can never land on a field with nothing on screen to draw it, which is how the contract in [Errors in hidden tabs](#errors-in-hidden-tabs) survives `required()` becoming a rule.

The verdict is the SERVER'S. Visibility is evaluated from the values that were POSTED (exactly the data the validator validates, so a request that overrides `validationData()` is read the same way), through the same machinery a reactive round trip uses, never from any claim the browser makes about what the reader could see. A sibling rule still reads an excluded field's posted value, which is what makes `confirmed` work against the `password_confirmation` above.

A value the form does not let the reader write is not let to decide either. A `disabled()` field and a `dehydrated(false)` field both post a value, and a condition reading one would otherwise read whatever the browser sent: the walk replaces that value with the field's own literal default before any condition runs, inside a repeater row as much as at the top level. That is the same trust line a [non-navigating save](23-saving-without-navigating.md) draws for what it will persist.

Composition WIDENS `validated()`. Before it, a key your request never named was never in `validated()`; the derived map carries an entry for every named field in the schema, so a request that adopts composition and mass-assigns `validated()` starts writing every schema field. The two levers that narrow it back are the field's own `dehydrated(false)` and an `ownRules()` entry of `['exclude']` for the key.

### The operation and the record

A condition or rule that reads `$operation` or `$record` must see what the page rendered with, or a field the page drew could be excluded here. A resource's store and update handlers put the operation and the record on the request before your request resolves, and the composed form takes them. On your own routes, set them in `schema()`, which the composed form keeps:

```php
protected function schema(): Form
{
    return AccountPage::accountForm()
        ->operation(Operation::Edit)
        ->record(Account::findOrFail($this->route('account')));
}
```

### Numbers arrive as numbers

A numeric field's value reaches `validated()` and `safe()` as a number, cast as Filament casts its state: an `integer()` input's to an integer, every other numeric field's to a float, so `"42"` becomes `42.0` and `"1e2"` becomes `100.0`, and a number the renderer posts is cast the same way. It applies to a [Slider](31-slider.md), to each handle of a range, and to a `number` [TextInput](02-text-input.md), inside repeater rows and builder blocks too, where each row is judged by its own block. A value that is not a number is left as posted, for the rules to refuse.

A `numeric` rule alone converts nothing. The conversion belongs to the field, so a [Currency](25-currency.md) amount stays the decimal string it is designed to be even when your request adds `numeric` to it.

Two fields answering to one name are refused, at validation and at serialization, because a rule set, an error and a posted value can each belong to only one of them. A select's `createOptionForm()` and `editOptionForm()` fields are not part of the form that holds the select (they post to the option route), so they neither collide with its fields nor derive rules for it.

None of this reaches the wire. Rules, attributes, messages and the dehydration flag are server-side declarations; `required()` still serializes its asterisk, and that prop is the only one the whole feature touches. The walk costs one pass over the built form per `rules()` call, measured at 77 to 245 microseconds on the playground's real forms (flat in the number of repeater rows past `maxItems()`) against the 320 to 2100 Laravel spends validating the composed rules. It runs on a full submit and on every Precognition round trip, because both ask the request for its rules.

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

A composing request derives most of that map. The field's own key carries `array` plus the bounds its `minItems()` and `maxItems()` declare, and `nestedRecursiveRules()` on the field emits the `{name}.*` entry, with a multi-valued choice field's option whitelist already inside it. The `FormRequest` still names any key it wants to say something else about, and its word replaces the derived one.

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

A composing request derives those same keys. A repeater or a builder emits ONE wildcard entry (`line_items.*`) that compiles once per submitted row through the same per-element seam Laravel's own `Rule::forEach` uses (Oriel's compiler parses only the row's slice, where `Rule::forEach` re-parses the whole body per row and grows quadratic in the row count), which the validator expands against the rows that were actually submitted: each row's item schema is walked with that row's own values in hand, so a per-row condition is answered per row, and each failure is reported under the row's concrete key (`line_items.1.description`) exactly as a hand-written wildcard rule reports it. A field hidden by its own row's condition derives `exclude` for that row alone. Custom attributes and messages are keyed by the wildcard path instead (`line_items.*.description`, and `line_items.*.description.required` for a message), which Laravel resolves back from the concrete key. A simple repeater's rules land on the element itself, so a failing value comes back keyed `emails.1`. A row past the repeater's `maxItems()` compiles to nothing, and the repeater's own `max:` rule is what reports the excess, so a flood of forged rows buys no work. A row that is not an object at all (a forged scalar where the item schema expects fields) fails `array` under its own key. A builder additionally requires each row's `type` and requires it to name a declared block, so a row of an undeclared type is rejected on that key rather than passing with its data unvalidated.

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

A field that a condition has HIDDEN is a third way a form can conceal something, and unlike a tab or a collapsed section it cannot be revealed, because neither the field nor its container is there. A composing request keeps the promise above structurally there: the hidden field, and everything beneath a hidden container, derives `exclude`, so no failure can be reported where nothing is drawn. [Reactivity](16-reactivity.md#validating-a-conditional-field) covers the same ground for a request that composes nothing and scopes the rule by hand. The next section is what happens when your request overrides that derivation anyway.

## When a failure has no field

The derivation above is structural, not absolute. Your `FormRequest` stays the authority over any key it names itself, so writing `'tax_reference' => ['required']` replaces whatever the schema derived for that key, including a derived `exclude`. Do that for a field a condition has hidden and the response is a 422 keyed to something with nothing on screen to draw it on.

Every other kind of failure has somewhere to go. A field draws its own message. A compound field draws its children's. A repeater whose row is gone says so in its own words. This is the one case with no owner, so the form draws it:

> This form could not be saved, and the problem below is not shown beside any field on this page.
>
> The tax reference field is required.

The notice carries your server's own message and no field label of its own, because the label it would invent names the one thing this situation guarantees is off screen. It is announced (`role="alert"`) and it sits beside the submit, where the reader has just pressed a button that appeared to do nothing.

It is scoped to the form that submitted. Errors reach the client in one bag per page, so every other form on the page is holding keys it has no fields for; only the form whose own submit was refused draws anything.

Treat it as a smoke alarm rather than a feature. Seeing it means your rules and your schema disagree about which fields exist, and the fix is in one of the two:

- the rule names a field the schema no longer renders, so scope the rule the way the schema scopes the field, or drop it; or
- two forms POST to one route, so the request composes rules from a schema that is not the one the reader filled in. Give each form its own request.

Both are worth finding. Without the notice the first shows up as a save button that silently does nothing, which is the state this whole page exists to prevent.

## Divergences from Filament v5

Three deliberate departures, one capability Filament has no counterpart for, and one place the two agree that is worth stating because it looks like a departure.

- A disabled field is EXCLUDED rather than validated, where Filament validates it and then does not save it. Its posted value is the browser's, never the record's, so a rule on it would judge a value that is thrown away.
- `dehydrated(false)` EXCLUDES the key rather than validating it and then dropping the value. Filament keeps validating a non-dehydrated field unless `validatedWhenNotDehydrated(false)` is called as well, and Laravel has no rule for "validate, then drop", so there is one lever here where Filament has two. `dehydrateStateUsing()` is not ported: there is no dehydration step to hook, the form posting its values verbatim, so a value transform belongs to the code that owns the write.
- Item keys are INDEXES, not UUIDs. Filament registers one child schema per item keyed by a uuid, so its keys read `line_items.<uuid>.description`; Oriel's read `line_items.1.description`, which is what the wire already carries and what the renderer already routes errors by.
- The form level notice above has NO Filament counterpart. Every error v5 draws is drawn inside a field wrapper (`packages/forms/src/Components/Field.php`, verified at v5.7.8), and v5 renders no form level error surface at all: `$errors->all()` and `$errors->any()` appear nowhere in its packages. So a v5 form refused on a key it does not render is refused silently too. This is one of the few places Oriel goes past parity rather than toward it, and it is here because the contract at the top of this page is one Oriel chose to keep.
- A builder's block type whitelist is STRICTER. Filament registers a bare `required` on the discriminator; Oriel also requires the submitted type to name a declared block, since a block of an undeclared type would otherwise pass with its whole payload unvalidated.
- Messages name the LABEL, not the row, exactly as Filament's do: the label with its first character lowercased, so a failure on the third row reads "The hours field is required." and the row is identified by the error's key rather than by its text.

Design rationale: [ADR-0005 Forms wire protocol](../adr/0005-forms-wire-protocol.md), [ADR-0032 Layout completion](../adr/0032-layout-completion.md), [ADR-0041 Wizard and multi-step actions](../adr/0041-wizard-and-multi-step-actions.md), [ADR-0048 Field conditionality and reactive state](../adr/0048-field-conditionality-and-reactive-state.md), and [ADR-0073 Validation composition](../adr/0073-validation-composition.md), the last of which is why the field options above are rules at all.

Related pages: [Forms getting started](01-getting-started.md), [Tabs](../04-components/08-tabs.md), [Wizard](../04-components/10-wizard.md), [Notifications](../07-notifications.md), [Text input](02-text-input.md).
