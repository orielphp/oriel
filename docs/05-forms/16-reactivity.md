# Reactivity

A field can appear, disappear, or become read-only in response to what the reader has already filled in, and a change to one field can compute the value of another. You write those rules as ordinary PHP closures on the schema, and they run on the server.

## Showing a field only when it applies

Give `visible()` a closure that reads another field with `$get`.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make(route('accounts.store'))
    ->schema([
        Select::make('type')
            ->label('Account type')
            ->options(['individual' => 'Individual', 'company' => 'Company'])
            ->live(),
        TextInput::make('company_name')
            ->label('Company name')
            ->visible(fn (Get $get): bool => $get('type') === 'company'),
    ])
```

Two things make this work, and both are worth knowing.

The field that drives the condition is marked `live()`. Without it, nothing tells the page that a change to `type` should be reconsidered. The field being shown or hidden needs no marking at all.

`$get` reads the form's current values. It resolves into the closure by the parameter name `$get` or by the `Get` type hint, so `fn ($get)` and `fn (Get $get)` are the same thing.

`hidden()` is the inverse and takes the same closure. A field must be both visible and not hidden to appear, so the two can be combined.

## What happens when a field is hidden

A hidden field is not on the page at all. It is not in the HTML, it holds no value, and it does not submit. That is the same thing Filament does, and here it falls out of how the schema is built rather than being enforced separately: an invisible component and everything under it are left out of the tree the browser receives.

This has one consequence you must handle, covered under [Validating a conditional field](#validating-a-conditional-field) below.

## Disabling instead of hiding

`disabled()` takes the same kind of closure, for when a field should stay visible but not be editable.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([
        Select::make('billing_period')
            ->label('Billing period')
            ->options(['monthly' => 'Monthly', 'annual' => 'Annual'])
            ->helperText('A company account is billed annually.')
            ->disabled(fn (Get $get): bool => $get('type') === 'company'),
    ])
```

A disabled field still submits, unlike a hidden one, but its value is not written: it derives `exclude`, so it never reaches `validated()`. Call `dehydrated()` on it to write it anyway, as Filament does, and its posted value is then validated like any other.

## Computing one field from another

`afterStateUpdated()` runs on the server when the field's own value changes, and `$set` writes to another field.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Set;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([
        Select::make('country')
            ->label('Country')
            ->options(['gb' => 'United Kingdom', 'fr' => 'France'])
            ->live()
            ->afterStateUpdated(function (Set $set, mixed $state): void {
                $set('currency', $state === 'gb' ? 'GBP' : 'EUR');
            }),
        TextInput::make('currency')->label('Currency')->disabled(),
    ])
```

Because the hook runs on the server, the rule that decides the value never travels to the browser. A lookup table, a database query, or a pricing calculation all work here, and the reader's page only ever receives the answer.

**Reactive state is a claim, not a fact.** The values your hook receives through `$state`, `$old` and `$get` were posted by the browser, so they are reader controlled input in exactly the way a request parameter is. Oriel guards the endpoint itself (it inherits every middleware the page declares, so a page behind `auth` has a reactive endpoint behind `auth` too) and it does not act on the posted state in any way of its own. What it cannot guard is what your closure does with the values. A hook that resolves a posted identifier into a query must scope that query itself, the same way a controller would:

```
->afterStateUpdated(function (Set $set, mixed $state): void {
    $project = auth()->user()->projects()->find($state);

    $set('budget', $project?->budget);
})
```

Reaching for `Project::find($state)` instead would answer for any id the reader cares to post, and the echo returns the answer. Treat a reactive hook as an endpoint you wrote, because it is one.

The closure can receive `$state` (the new value), `$old` (the previous one), `$get`, `$set`, `$operation`, and `$component`. Hooks are added rather than replaced, so calling `afterStateUpdated()` twice registers two hooks; passing `null` clears them.

**Setting a field does not trigger that field's own hook.** This is what stops two fields that compute each other from looping. If you want the cascade, ask for it:

```
$set('currency', 'GBP', shouldCallUpdatedHooks: true);
```

## Choosing when a field reacts

`live()` decides when the page tells the server that a value moved. It takes Filament's three forms.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([
        TextInput::make('search')->live(),              // on every keystroke
        TextInput::make('notes')->live(onBlur: true),   // when the field loses focus
        TextInput::make('slug')->live(debounce: 500),   // 500ms after typing stops
    ])
```

A bare `live()` reacts on every keystroke. For a field a reader types into rather than picks from, `onBlur: true` or a `debounce` is usually what you want: it is one request instead of one per character, and a validation message will not appear halfway through an email address.

`onBlur` and a `debounce` together are refused, because only the first of them could ever take effect.

`live()` also drives live validation, so the same setting governs both. See [Validation](07-validation.md#validating-live).

## Validating a conditional field

Your `FormRequest` is still the only thing that ENFORCES what is valid. A hidden field submits nothing, so a `required` rule on one would fail a submit with a message pointing at a field that is not on the page. That breaks the promise made in [Validation](07-validation.md#errors-in-hidden-tabs) that a form never hides a validation failure.

A request that composes the schema gets the scoping for nothing. The form's own walk derives an `exclude` rule for a hidden field and for everything beneath a hidden container, so the branch the reader was never shown is dropped from the validated data and none of its rules run. [Composing rules from the schema](07-validation.md#composing-rules-from-the-schema) has the request-side half.

The verdict is the SERVER'S either way. Visibility is decided by evaluating the same conditions against the values that were POSTED, through the same `Get` machinery the closures on this page use, and never from any claim the browser makes about what was on screen. That invariant is why the derived exclusion can be trusted at all, and it is the part of ADR-0048 D2 that survives its amendment: the schema became a rules SOURCE, the request stayed the authority, and nothing in the exclusion asks the client what it drew.

For a request that does NOT compose, scope the rule by hand with `Rule::excludeIf`, reading the same value the condition reads. The pattern is still exactly right.

```php
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    public function rules(): array
    {
        $isCompany = fn (): bool => $this->input('type') === 'company';

        return [
            'type' => ['required', 'in:individual,company'],
            'company_name' => [Rule::excludeIf(fn (): bool => ! $isCompany()), 'required', 'string', 'max:255'],
            'full_name' => [Rule::excludeIf($isCompany), 'required', 'string', 'max:255'],
        ];
    }
}
```

When `excludeIf` excludes a key, the key is dropped from the validated data and every remaining rule on it is skipped, so the `required` cannot fire on a branch the reader was never shown.

Written this way the condition appears twice, once in the schema and once in the rules, and composition is what removes the duplication: the derived `exclude` reads the schema's own condition, so there is one place to change it. What does not change either way is who decides. The schema is a rules source, the request composes it and wins per key, and the server never decides what to validate from what the browser claimed was visible.

## Reading a field inside a repeater

Inside a [Repeater](14-repeater.md) item, a path is relative to that item, so a closure names its sibling directly and does not need to know which row it is in.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([
        Repeater::make('lines')->schema([
            Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
            TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind') === 'hours'),
        ]),
    ])
```

To read past the item, ask for the whole path:

```
->visible(fn (Get $get): bool => $get('mode', isAbsolute: true) === 'detailed')
```

Each row is evaluated on its own, so the field appears in the row whose value revealed it and nowhere else. Two lines charged differently show two different sets of fields.

One timing detail is worth knowing, because it is visible. A row you have just ADDED shows the short shape until it has had one reaction: the row is added in the browser with no request, which is what makes adding one instant, and the server has not yet been asked what that row should look like. Choosing the value that reveals a field is itself a reaction, so in practice the reveal arrives with the choice that asks for it.

A row you FILLED is different, and this is the distinction worth holding on to. A form filled from a record, the ordinary edit screen, paints each row in its correct shape on the first render, before anything has been sent. The values are already on the server when the schema is built, so the conditions resolve there rather than waiting for a round trip, and there is no flash of the wrong shape for the reader to see. This holds for a [Builder](15-builder.md)'s blocks and for a `simple()` repeater's rows in the same way.

```php
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([
        Repeater::make('lines')->schema([
            Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
            TextInput::make('rate')->visible(fn (Get $get): bool => $get('kind') === 'hours'),
        ]),
    ])
    // The saved rows. The hourly line shows its rate immediately; the fixed one
    // does not, and neither waits for a request.
    ->fill(['lines' => [['kind' => 'hours'], ['kind' => 'fixed']]])
```

The one thing a first render cannot see is a value produced by a closure default, because evaluating that closure is what needs the state in the first place. Writing a closure default AND reading that same field from another closure on the same first render is the only case where a condition has nothing to read.

What you type is never lost to a reveal. Values stay with the browser and only the SHAPE comes from the response, so a reaction that arrives while you are typing in another field on the same row leaves that field alone.

## Showing a field only on some operations

Inside a [Resource](../08-resources.md), `visibleOn()`, `hiddenOn()` and `disabledOn()` take the operation a form is being rendered for.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;

Form::make(route('accounts.store'))
    ->operation(Operation::Create)
    ->schema([
        TextInput::make('password')->visibleOn(Operation::Create),
        TextInput::make('slug')->disabledOn(Operation::Edit),
        TextInput::make('reference')->hiddenOn([Operation::Create, Operation::View]),
    ])
```

Each takes a case, its string value, or a list mixing both. Any closure on the schema can also read `$operation` directly, as a string:

```
->helperText(fn (?string $operation): string => $operation === 'create' ? 'Pick a starting plan.' : 'Changing this re-bills.')
```

## What this costs

Each reaction is one request. It posts the form's current values and receives that form alone, rebuilt, and the browser patches it in without navigating, so scroll position, focus, and anything typed into another field are all kept. Nothing else on the page is rebuilt by it: a table beside the form does not run its query again, and another form on the page is not touched.

On the largest form in the reference application (23 fields, including a repeater and a builder) one reaction is 3 queries and about 10 KB, and completes in 13 to 21 milliseconds against a local server. `onBlur` and `debounce` are how you turn a field that would otherwise react on every keystroke into one request.

Values are posted, never rules. Nothing about a condition reaches the browser, so a rule may read anything the server can read.

## More than one form on a page

The values a form posts belong to that form. The page hands them to the form that sent them and to no other, so a second form on the same page keeps every field its own reader revealed while the first one reacts. The form is named by its `key()`, else its action, else the url of its [save that does not navigate](23-saving-without-navigating.md). Two reactive forms on one page that one name would address are refused, naming it, and so is a reactive form with none of the three: give each its own `key()`. A form's position on the page is never its name, because the page's content can change shape between two requests, and a name that moved would carry one form's values to another.

A request the form did not send, such as a sort on a table beside it, a poll, or a deferred section arriving elsewhere on the page, rebuilds the page from each form's first values rather than from what its reader has entered. A form whose reader has changed nothing takes the rebuilt form as it is. A form whose reader holds other values keeps drawing what the reader sees and asks for itself once, so whatever the server now draws for those values arrives, and a field the reader revealed never leaves the page in between. That is one extra request per rebuild for each such form. The forms on a page send these requests one at a time, because a request to the reactive endpoint would otherwise cancel another form's request in flight.

A submit waits for its form's request still in flight rather than cancelling it, and draws nothing that request answers. Laravel saves the whole session when a request ends, so a request cancelled in the browser still finishes on the server and would overwrite the errors or the notice the submit left for the page it redirects to. On a page, no form's request is sent while a submit is in flight either.

## When a form cannot react

A form inside an Oriel [Page](../06-pages.md) or a [Resource](../08-resources.md) page reacts automatically. A form you assemble by hand into an envelope has no page behind it to rebuild its schema, so a closure that reads `$get` on one raises an error naming what is missing. Give it the URL that rebuilds it:

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('accounts.store'))
    ->reactive(route('accounts.build'))
    ->schema([TextInput::make('name')->label('Name')])
```

A form inside an action's modal reacts too, through the same page endpoint, once the action has a `key()`. What its closures can see, and why it never disturbs the page's own forms, is covered in [modals and effects](../14-modals-and-effects.md#fields-that-react-inside-the-modal).

Design rationale: [ADR-0048 Field conditionality and reactive state](../adr/0048-field-conditionality-and-reactive-state.md), and [ADR-0017 Serialization-time closures](../adr/0017-serialization-time-closures.md), which introduced these closures before there was any state for them to read.

Related pages: [Validation](07-validation.md), [Forms getting started](01-getting-started.md), [Repeater](14-repeater.md), [Resources](../08-resources.md).
