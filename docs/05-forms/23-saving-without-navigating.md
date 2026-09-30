# Saving without navigating

A form normally commits by submitting: the browser posts, the server answers with a redirect, and a new page arrives. Some forms cannot work that way. A settings toggle should save the moment it is flipped. A long entry form should let a reader save one section and carry on. An apply button should post one value and get an answer back into the page.

`saveUsing()` gives a form a second way to commit, with no page visit and no new render.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;

Form::make(route('settings.update', $workspace))
    ->saveUsing(route('settings.save', $workspace), 'patch')
    ->authorizeSaveUsing(fn (?User $viewer): ?bool => $viewer?->is($workspace->owner))
    ->schema([
        Toggle::make('notifications_enabled')
            ->label('Email notifications')
            ->savesOnChange(),
    ]);
```

That is a complete feature. Flipping the toggle sends a `PATCH` to the save url, the record is written, and the reader stays exactly where they were.

## It sends what a submit sends

The single most important thing to know: **a non-navigating save posts the form's whole state, the same body a submit posts.** It is not a per-field write.

This is deliberate, and it is what keeps the two paths from drifting apart. One `FormRequest` validates both, because both receive the same keys. A field needs nothing extra to be savable. And a trigger is only ever a trigger: a toggle saying `savesOnChange()` is saying "when I change, save the form", never "save only me".

So the same `FormRequest` you already wrote serves both:

```php
class WorkspaceSettingFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notifications_enabled' => ['sometimes', 'boolean'],
            'visibility' => ['sometimes', 'in:private,team,public'],
        ];
    }
}
```

Use `sometimes` throughout. A save is not always a whole form: a conditional field the schema no longer renders stops being posted (see [reactivity](16-reactivity.md)), and an omitted field is not a failed one.

## The four shapes it covers

Every one of these is the same mechanism with a different trigger.

**A setting that saves on change.** A toggle, or a select, committing the moment it changes.

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;

Toggle::make('notifications_enabled')->savesOnChange();
```

**A field that saves when the reader leaves it.** A text input writing on every keystroke would be one request per character, so it waits for blur.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;

TextInput::make('display_name')->savesOnChange(onBlur: true);
```

**A section with its own save button.** An action carrying `savesForm()` commits the form it sits inside. It has no url of its own: the endpoint belongs to the form, so two buttons saving the same form cannot disagree about where it writes. One with no form around it at all, or drawn in a modal, which renders outside the form around its opener, is refused as the page is built, since it would save nothing. It counts wherever the form draws it: beside its fields, on a table inside the form (a header, toolbar or row action, or a column's own action), on an entry's own action, or in a repeatable entry's items. The same places are searched for one with no form around it.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Section;

Section::make()
    ->heading('Access')
    ->schema([
        Select::make('visibility')->options(['private' => 'Private', 'team' => 'Team']),
    ])
    ->footer([
        Action::make('Save access')->savesForm()->button(),
    ]);
```

**An apply button whose answer comes back into the page.** The endpoint may return a `state` object, and the named fields are written from it. A discount code that recalculates a total, or a timestamp the server owns, both work this way.

A form may keep its ordinary submit alongside all of these. They do not compete for its state, because there is only one state.

## The controller

Core owns the boundary. Your controller owns the write. That division is the same one inline cell editing and record reordering already use.

```php
use App\Http\Requests\WorkspaceSettingFormRequest;

class WorkspaceSettingSaveController
{
    public function __invoke(WorkspaceSettingFormRequest $request, WorkspaceSetting $setting): JsonResponse
    {
        $form = WorkspaceSettingsPage::form($setting);

        $state = $form->validateSave($request, $setting);

        $setting->forceFill($state)->save();

        return response()->json([
            'state' => ['saved_at' => $setting->updated_at?->format('H:i:s')],
            'oriel' => ['notifications' => [
                Notification::make()->title('Workspace saved')->success()->toArray(),
            ]],
        ]);
    }
}
```

Three things are worth pointing out.

**Build the same form you rendered.** `validateSave()` reads which fields are writable, and who may write them, off that schema. Building it in one place and calling it from both the page and the controller is what makes the declaration that drew the affordance the declaration that guards the write.

**The notification travels in the response body, not the session.** Nothing navigated, so a flashed notification would have no response to ride on and would surface later on an unrelated page. The `oriel` key carries it inline instead.

**`validateSave()` throws rather than returning a failure.** An `AuthorizationException` renders as a `403`, which the renderer recognises and tells the reader about. A `ValidationException` from your `FormRequest` renders as the usual `422`, and the messages land beside the fields.

## Authorization

**Every save states who may perform it.** A form declaring `saveUsing()` must also declare one of:

```php
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;

// Either state who may write,
Form::make('/settings')
    ->saveUsing('/settings/save')
    ->authorizeSaveUsing(fn (?User $viewer): ?bool => $viewer?->is($record->owner))
    ->schema([Toggle::make('notifications_enabled')->savesOnChange()]);

// or state that nobody needs checking.
Form::make('/settings')
    ->saveUsing('/settings/save')
    ->saveWithoutAuthorization()
    ->schema([Toggle::make('notifications_enabled')->savesOnChange()]);
```

Omitting both is an error, and that is on purpose. If omission meant "anyone may write", a form that should have been guarded and simply was not would look exactly like one that needed nothing. Making you say which you meant is cheap; finding out the other way is not.

The closure receives `$viewer` (the request's authenticated user, or null), `$record`, and `$request`, resolved by name or by type.

**Anything other than a literal `true` refuses.** Write the check the natural way and it fails closed for you:

```php
fn (?User $viewer): ?bool => $viewer?->is($record->owner)
```

For a signed-out reader that chain answers `null`, not `false`, and `null` is a refusal here. A boundary that only refused `false` would have let it through.

The check runs **server side, inside the boundary, before anything is written**. Hiding the affordance is not authorization: a request can always be made by hand. And the same check covers your ordinary submit if you route it through `validateSave()` too.

## What a save is allowed to write

The body is bounded to the fields the form declares, read from your schema and never from the request. There are two tiers.

A key naming **no field at all** refuses the whole write. No honest client sends one, because the client builds its body from the same schema, so such a key is stale or forged and half-succeeding silently would be worse than failing.

A key naming a **declared but disabled** field is dropped. An honest client does send one, because a disabled field's value is part of the form's state, so refusing would break the ordinary case. The value simply never reaches your record. A disabled field that calls `dehydrated()` is written like any other.

Rules are not checked here. Validation is your `FormRequest`'s job, as it is for every Oriel form.

## What the reader sees when a save fails

The renderer speaks for the four outcomes the reader can do something about, and stays quiet for the one they cannot.

| Response | What happens |
| --- | --- |
| `200` | The `state` answer is written into the named fields; your notification shows. |
| `403` | The change is put back, and the reader is told they are not allowed. |
| `422` | The messages land beside the fields, and the reader's input is **kept** so they can fix it. |
| `401`, `419` | The change is put back, and the reader is told to reload. |
| `429` | The change is put back, and the reader is told to wait. |
| `500`, no network | The change is put back, silently. A toast per dropped request during a flaky connection is noise. |

Putting a change back matters more than it sounds. A toggle left on while the record says off is a lie the reader then acts on. Only fields the reader has not touched since the request left are restored, so a keystroke that raced the response survives it.

## Two saves at once

A reader can flip two toggles faster than one round trip. The second save is not dropped: it is queued, and it fires when the first lands, reading the form's state at that moment. Last write wins, and no write is lost.

## Trust

**The state a save carries is reader-controlled input, in exactly the way a request parameter is.** Oriel bounds which fields it may name and checks who is asking, and it does not act on the values in any way of its own. What it cannot do is decide what your closures do with them. A closure that resolves a posted identifier into a query must scope that query itself, the same way a controller would. This is the same duty [reactivity](16-reactivity.md) records for its own hooks.

## Filament differences

Filament v5 has no counterpart to this. It ships no partial save, no per-step save, and no autosave; a v5 author who wants one writes their own Livewire method. v5 can afford that because its schema lives in a stateful component that spans requests, which Oriel deliberately does not have, so this is a design of Oriel's own rather than a port.

One place v5 **is** the model: `Filament\Actions\Action` re-checks its authorization at the write entry point rather than only at render time, and so does this. One place it is not: v5's inline-editable table columns skip model policies altogether, which its own source says plainly. Oriel does not reproduce that.

## Not yet built

**A debounced whole-form autosave** — a timer that commits quietly while the reader works — is not here. The trigger vocabulary above is deliberate rather than partial: a debounce on `savesOnChange()` would be half an autosave under a name that does not say so. It is recorded as planned work with its mechanism named.
