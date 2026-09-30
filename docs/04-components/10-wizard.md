# Wizard

A wizard walks a reader through a long form one step at a time, and refuses to move on until the step in front of them is valid. It sits beside [Tabs](08-tabs.md) rather than replacing it: tabs let you look anywhere, a wizard makes you go in order.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Form::make(route('projects.store'))
    ->submitLabel('Create project')
    ->schema([
        Wizard::make()
            ->label('Create a project')
            ->steps([
                Step::make('Project')
                    ->description('Name it and say who to reply to.')
                    ->schema([
                        TextInput::make('project')->label('Project name')->required(),
                        TextInput::make('contact_email')->label('Contact email')->required(),
                    ]),
                Step::make('Review')
                    ->schema([
                        TextInput::make('owner_email')->label('Owner email')->required(),
                    ]),
            ]),
    ])
```

Every step's fields belong to one form and post together. Back and Next come from the wizard, and on the last step the wizard draws the form's own submit, so there is never a second submit button under a step that is not finished.

## What Next validates, and why there is no new endpoint

This is the part worth reading before you design a wizard around it.

Next does not post the form and it does not call a per-step route. It sends a **Precognition validate-only** request to the form's own action, scoped to the fields that step owns. Laravel receives it, resolves your `FormRequest`, **removes every rule outside that scope**, validates what is left, and answers `204 No Content` when the step is clean or `422` with that step's errors when it is not. Your controller body never runs.

That means there is no second authority on validation. The rules that gate step one are the same rules that run on the final submit, written once in one `FormRequest`:

```php
use Illuminate\Foundation\Http\FormRequest;

class SetupWizardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Step one.
            'project' => ['required', 'string', 'min:2'],
            'contact_email' => ['required', 'email'],
            // Step two.
            'invites' => ['array', 'max:5'],
            'invites.*' => ['email'],
            // Step three.
            'owner_email' => ['required', 'email', 'different:contact_email'],
        ];
    }
}
```

The route needs Laravel's precognition middleware, which is the same middleware a `live()` field already needs:

```php
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

Route::post('projects', fn () => back())
    ->middleware(HandlePrecognitiveRequests::class)
    ->name('projects.store');
```

A rule outside the step's scope is not merely ignored. It is never registered on the validator, so a `unique` rule does not touch the database and a rule closure does not run. Stepping through a five-step form costs five small validations of five small rule sets, not five full ones.

## Compound fields, and the dotted keys the gate sends

A step sends two patterns per field: the field's name, and the same name followed by `.*`. Both are needed, and the reason is how Laravel matches them.

A validate-only pattern is compared against each **rule key**, anchored at both ends, with `*` standing for exactly one dotted segment. So `invites` matches the rule key `invites` and never `invites.*`, while `invites.*` matches `invites.0` and never `invites`. A step containing a tags input, a key-value field, or a checkbox list therefore needs both patterns, or its child rules would go unchecked until the final submit and surface as a failure the gate should have caught.

You do not have to do anything for this. It is what a step sends.

## Rules that span steps

A rule may reference a field on another step. The validator sees the whole submitted payload rather than only the scoped subset, so `different:contact_email`, `required_with:`, `confirmed`, and friends resolve exactly as they would on a full submit.

There is one ordering rule to follow, and it is a consequence of walking forwards. **Put a cross-step rule on the later field.** A rule on step one that references a step-three field is evaluated while that field is still empty, which no amount of scoping can fix. Written the other way round, on the later field, it is checked at the step where the reader has finally supplied both halves.

## When the submit fails on a step you have left behind

A step can be valid when you pass it and invalid by the time you submit, most often because you went back and changed something. The final submit runs every rule, so it catches that, and the wizard then **navigates back to the earliest step carrying an error** rather than marking it and hoping you find it. Marking alone works for tabs, where every tab is one click away; in a wizard, a step you are not on is not on screen at all.

Every step that carries an error is also marked in the progress list, with an icon and text rather than colour alone, so a second failure further along is visible once you fix the first.

## When the check itself fails

A Next that could not be checked is not the same thing as a step that is invalid, and the wizard does not conflate them. An expired session, a rate limit, or a dropped connection leaves the reader on the step with a short message saying the check could not be made, so they can retry. A silent button that appears to do nothing is the failure this is written to avoid.

## Starting somewhere else, and keeping your place

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Project')->schema([TextInput::make('project')->label('Project name')]),
    Step::make('Review')->schema([TextInput::make('owner_email')->label('Owner email')]),
])
    ->startOnStep(2)
    ->persistStepInQueryString()
```

`startOnStep()` takes a 1-indexed position. `persistStepInQueryString()` writes the current step's key into the URL (`?step=review` by default, and pass your own parameter name if `step` is taken), so a reload or a shared link opens where you were. It replaces the URL rather than pushing history, so Back in the browser still means back to the previous page.

## Turning the gate off

```php
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Sign up')->schema([Text::make('Your account is ready.')]),
    Step::make('Invite your team')->schema([Text::make('Nobody else has joined yet.')]),
])->skippable()
```

`skippable()` is Filament's name for this and Filament's behaviour, which is worth stating plainly because the name undersells it: a skippable wizard **validates nothing on advance**. Every marker becomes clickable and Next never checks anything. It is a stepper with a progress display, not a gate with shortcuts.

For the same reason, a wizard placed outside a `Form` has no gate either. There is nothing to validate against, so every step advances freely. That is a legitimate way to draw read-only progress:

```php
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make()
    ->label('Onboarding progress')
    ->skippable()
    ->steps([
        Step::make('Sign up')->icon('circle-check')->schema([Text::make('Your account is ready.')]),
        Step::make('Invite your team')->schema([Text::make('Nobody else has joined yet.')]),
    ])
```

## Step decoration

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Step::make('Project')
    ->description('Name it and say who to reply to.')
    ->icon('circle-check')
    ->completedIcon('check')
    ->columns(1)
    ->schema([TextInput::make('project')->label('Project name')])
```

`description()` prints under the step's name in the progress list. `icon()` sits in the step's marker, and `completedIcon()` replaces it once the reader is past that step; the default completed marker is a check, so name one only if you want a different glyph. `columns()` is the step's own grid, defaulting to two like a tab's.

A step's label is required. It names the step in the progress list and it derives the step's key, which is what the URL persists and what the renderer activates by. Set `key()` yourself when you want a stable identity that survives a reworded label.

## Icon-only step markers

`hiddenLabel()` takes a step's word out of the picture and leaves it in the marker's accessible name, which is what makes an icon-only stepper readable rather than merely compact.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Build')
        ->icon('circle-check')
        ->hiddenLabel()
        ->schema([TextInput::make('artifact')->label('Artifact')]),
    Step::make('Publish')
        ->schema([TextInput::make('channel')->label('Channel')]),
])
```

The word is still there: it stays in the step button's text for a screen reader, and the step's panel still names itself through that button. Hiding it removes the pixels, never the name, so a keyboard or screen-reader user reaches the same stepper a sighted reader does. Give a hidden-label step an `icon()`, or its marker falls back to its position number and the strip reads as a row of numbers.

A tab and a tabs container both refuse this flag, and deliberately: there the label really is the only thing naming the control, and Filament's own equivalent does nothing on either.

## Renaming Back and Next

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Project')->schema([TextInput::make('project')->label('Project name')]),
    Step::make('Review')->schema([TextInput::make('owner_email')->label('Owner email')]),
])
    ->nextAction(fn (Action $action): Action => $action->label('Continue'))
    ->previousAction(fn (Action $action): Action => $action->label('Go back')->color('gray'))
```

The closure receives the default control and returns it modified, which is Filament's shape. Only `label()` and `color()` reach the renderer: these controls issue a validate-only request and move a local step index, so they never navigate and never submit, and an action carrying `url()` or `action()` is refused by name rather than quietly trimmed.

## Hiding the step strip

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Upload')->schema([TextInput::make('file')->label('File')]),
    Step::make('Map the columns')->schema([TextInput::make('mapping')->label('Mapping')]),
])->hiddenHeader()
```

`hiddenHeader()` is Filament's name and Filament's behaviour: the progress markers are removed, not merely concealed. Back and Next still move, and the gate still gates. Reach for it when the surrounding page already tells the reader where they are, so a second progress display would be noise.

The per-step error markers live in the strip, so they go with it. A step that fails validation still reveals itself, because the reveal navigates to the erroring step rather than pointing at a marker, but a reader scanning for which step is unhappy has nothing to scan.

## The wizard's own words

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Team')->schema([TextInput::make('project')->label('Team name')]),
    Step::make('Confirm')->schema([TextInput::make('reply_to')->label('Reply-to address')]),
])
    ->submitLabel('Create the team')
    ->cancelLabel('Not now')
```

`submitLabel()` names the last step's primary control. The enclosing form's `Form::submitLabel()`, or a modal's `modalSubmitActionLabel()`, still reaches that button when the wizard sets nothing, so this is a shadow rather than a replacement, and the narrower scope wins.

`cancelLabel()` names the first step's dismiss control. That control is drawn in a modal whether or not you name it, which is Filament's behaviour, and this setter only changes its word. Outside a modal nothing is drawn, because a page form's way out is the page you routed away to rather than a button a wizard can invent.

## Deferring a step

`deferLoading()` on a `Step` withholds that step's fields until the reader arrives at it. The step itself, its label, its description and its icon, stays in the progress list from the first response, and the panel draws the same loading placeholder a deferred section does until the fields follow.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;

Wizard::make([
    Step::make('Account')->schema([TextInput::make('email')->required()]),
    Step::make('Billing')
        ->deferLoading()
        ->schema([TextInput::make('card')->required(), TextInput::make('vat')]),
    Step::make('Confirm')->schema([TextInput::make('note')]),
])
```

A step needs no `key()` to defer, because its key is already derived from its label. Three things are worth knowing.

**Next waits.** Next validates only the fields the reader holds, so a step whose fields have not arrived would pass it empty. While the step you are on is still withheld, Next is disabled, and it enables and validates that step's fields the moment they arrive. A step further ahead never holds Next, since nothing is validated for it yet. A wizard with no gate (`skippable()`, or one outside a form) holds nothing.

**The submit still covers every step.** The server composes its rules from the whole schema, withheld steps included, so a submit that never saw a step fails that step's `required` rule like any other. A form waits for every withheld step before it sends the submit, and asks for them at once, so the fields are part of what is sent (see [Deferring inside a form](../21-deferred-regions.md#deferring-without-a-region)).

**An error on a step that arrives failing reveals it.** When a step comes back after a failed submit, or arrives already carrying an error, the wizard marks it and moves to it, as it does for a step you had left behind.

A container that defers inside a step is still refused, and so is a step that defers inside a repeater item or a builder block.

Design rationale: [ADR-0120 The small tails](../adr/0120-the-small-tails.md).

## Accessibility

The progress list is an ordered list of buttons, and the current step carries `aria-current="step"`. It is deliberately not a tab list: tab lists are freely navigable, and a gated wizard's forward markers are disabled, so arrow-key roving focus would advertise navigation the widget refuses. Each step's panel is a group named by its own step button. Every step's position is announced ("Step 2 of 3"), because the number in the marker is decorative.

This was recorded here as a deliberate divergence from Filament v5 for as long as the page has existed, on the claim that v5 puts `role="tabpanel"` on a panel with no tab and no tab list anywhere. That claim is false, measured at v5.8.4 and at v5.8.2 alike. Filament's own step panel is `role="group"` named by `aria-labelledby` (`schemas/src/Components/Wizard/Step.php:177,180`), with a source comment making the same argument this paragraph used to make against it. The two frameworks agree, and `role="tabpanel"` really does appear in Filament at `schemas/src/Components/Tabs/Tab.php:165`, where there is a real tab list to own it. Corrected 2026-09-22 (ADR-0090).

When the step strip is hidden, each panel's name moves onto the panel itself. The button that otherwise names it lives inside the strip, so a bare removal would leave the panel pointing at an element that is no longer there, which is a defect assistive technology sees and a presence check does not. Filament solves it the same way, at `Wizard/Step.php:166,177-178`.

Design rationale: [ADR-0041 Wizard and multi-step actions](../adr/0041-wizard-and-multi-step-actions.md), and [ADR-0032 Layout completion](../adr/0032-layout-completion.md) for the hidden-error contract this extends.

Related pages: [Tabs](08-tabs.md), [Validation](../05-forms/07-validation.md), [Modals and effects](../14-modals-and-effects.md).
