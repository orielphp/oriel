<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Envelope;

/**
 * The Wizard node, its steps, and Action::steps().
 *
 * The last describe block drives real precognitive requests through a real FormRequest and pins
 * what validate-only does and does not scope.
 */
function wizardSteps(): array
{
    return [
        Step::make('Details')->schema([TextInput::make('name')->label('Name')]),
        Step::make('Review')->schema([Checkbox::make('confirmed')->label('Confirmed')]),
    ];
}

// The wire shape and its minimisation.

it('serializes a wizard with its steps and omits every default', function () {
    $node = Wizard::make(wizardSteps())->toNode();

    expect($node['type'])->toBe('wizard')
        ->and($node['props'])->not->toHaveKey('startOnStep')
        ->and($node['props'])->not->toHaveKey('skippable')
        ->and($node['props'])->not->toHaveKey('stepQueryStringKey')
        ->and($node['props'])->not->toHaveKey('nextAction')
        ->and($node['props'])->not->toHaveKey('previousAction')
        ->and($node['children'])->toHaveCount(2)
        ->and($node['children'][0]['type'])->toBe('step');
});

it('always carries the step chrome, because a step error is unknowable at serialization', function () {
    $translations = Wizard::make(wizardSteps())->toNode()['props']['translations'];

    expect($translations)->toBe([
        'next' => 'Next',
        'previous' => 'Back',
        'hasErrors' => 'Contains errors',
        'stepProgress' => 'Step :current of :total',
        'unavailable' => 'That step could not be checked just now. Try again.',
        // The cancel's default word. It is here rather than beside `cancelLabel` because the
        // control is drawn whether or not an author named it, and a page wizard cannot know at
        // serialization that its enclosure will never draw one.
        'cancel' => 'Cancel',
    ]);
});

it('emits the elected optional flags only when asked for', function () {
    $props = Wizard::make(wizardSteps())
        ->startOnStep(2)
        ->skippable()
        ->persistStepInQueryString('phase')
        ->toNode()['props'];

    expect($props['startOnStep'])->toBe(2)
        ->and($props['skippable'])->toBeTrue()
        ->and($props['stepQueryStringKey'])->toBe('phase');
});

// The flag is a plain opt-in boolean, so the assertion that matters beside it is the suppression
// one, with its positive control: a wizard that asks for no header omits the key, and a wizard
// that asks for one emits it true.
it('suppresses the step strip only when asked, and omits the flag otherwise', function () {
    $hidden = Wizard::make(wizardSteps())->hiddenHeader()->toNode()['props'];
    $shown = Wizard::make(wizardSteps())->toNode()['props'];

    expect($hidden['hiddenHeader'])->toBeTrue()
        ->and($shown)->not->toHaveKey('hiddenHeader');
});

it('turns the suppression back off without emitting a false', function () {
    expect(Wizard::make(wizardSteps())->hiddenHeader(false)->toNode()['props'])
        ->not->toHaveKey('hiddenHeader');
});

it('omits startOnStep at its default position and persistence when turned back off', function () {
    $props = Wizard::make(wizardSteps())
        ->startOnStep(1)
        ->skippable(false)
        ->persistStepInQueryString(null)
        ->toNode()['props'];

    expect($props)->not->toHaveKey('startOnStep')
        ->and($props)->not->toHaveKey('skippable')
        ->and($props)->not->toHaveKey('stepQueryStringKey');
});

it('resolves the optional flags from closures too', function () {
    $props = Wizard::make(wizardSteps())
        ->startOnStep(fn (): int => 2)
        ->skippable(fn (): bool => true)
        ->persistStepInQueryString(fn (): string => 'phase')
        ->toNode()['props'];

    expect($props['startOnStep'])->toBe(2)
        ->and($props['skippable'])->toBeTrue()
        ->and($props['stepQueryStringKey'])->toBe('phase');
});

it('refuses a start position that is not a step, from either form', function () {
    expect(fn () => Wizard::make(wizardSteps())->startOnStep(0))
        ->toThrow(InvalidArgumentException::class, '1-indexed');

    expect(fn () => Wizard::make(wizardSteps())->startOnStep(fn (): int => 0)->toNode())
        ->toThrow(InvalidArgumentException::class, '1-indexed');

    expect(fn () => Wizard::make(wizardSteps())->startOnStep(fn (): string => 'two')->toNode())
        ->toThrow(InvalidArgumentException::class, 'integer position');
});

it('refuses a nameless step query parameter but accepts null to stop persisting', function () {
    expect(fn () => Wizard::make(wizardSteps())->persistStepInQueryString(''))
        ->toThrow(InvalidArgumentException::class, 'cannot be empty');

    expect(Wizard::make(wizardSteps())->persistStepInQueryString(null)->toNode()['props'])
        ->not->toHaveKey('stepQueryStringKey');
});

it('derives a step key from its label and leaves an explicit key alone', function () {
    $children = Wizard::make([
        Step::make('Invite your team')->schema([Text::make('x')]),
        Step::make('Review')->key('final')->schema([Text::make('y')]),
    ])->toNode()['children'];

    expect($children[0]['key'])->toBe('invite-your-team')
        ->and($children[1]['key'])->toBe('final');
});

it('accepts steps through make or through steps, identically', function () {
    expect(Wizard::make(wizardSteps())->toNode())
        ->toBe(Wizard::make()->steps(wizardSteps())->toNode());
});

// The children guards.

it('refuses a child that is not a step', function () {
    expect(fn () => Wizard::make([Text::make('Loose content')]))
        ->toThrow(InvalidArgumentException::class, 'only Step children');
});

it('refuses a wizard with no steps at all', function () {
    expect(fn () => Wizard::make()->steps([]))
        ->toThrow(InvalidArgumentException::class, 'at least one step');
});

it('refuses a wizard serialized with no steps, however it was made', function () {
    expect(fn () => Wizard::make()->toNode())->toThrow(InvalidArgumentException::class, 'at least one step')
        ->and(fn () => Wizard::make([])->toNode())->toThrow(InvalidArgumentException::class, 'at least one step')
        ->and(Wizard::make()->steps([Step::make('Details')])->toNode()['children'])->toHaveCount(1);
});

it('requires a step label, because it is both the name and the key', function () {
    expect(fn () => Step::make())->toThrow(InvalidArgumentException::class, 'non-empty label');
    expect(fn () => Step::make(''))->toThrow(InvalidArgumentException::class, 'non-empty label');
});

it('refuses hiddenLabel() on the wizard, whose label is never drawn, as tabs and fieldset do', function () {
    expect(fn () => Wizard::make([Step::make('Details')])->label('Checkout')->hiddenLabel())
        ->toThrow(InvalidArgumentException::class, 'hiddenLabel() has no renderer support on a wizard')
        ->and(Wizard::make([Step::make('Details')])->label('Checkout')->toNode()['props']['label'])->toBe('Checkout');
});

// hiddenLabel() hides the step label visually and keeps the accessible name: `Wizard.php:484` at
// v5.8.4 keeps the label text in the button and adds `fi-sr-only` to its span. The flag rides the
// shared concern, so the positive control beside it is the omission.
it('hides a step label visually only when asked, and omits the flag otherwise', function () {
    $hidden = Step::make('Details')->hiddenLabel()->toNode()['props'];
    $shown = Step::make('Details')->toNode()['props'];

    expect($hidden['hiddenLabel'])->toBeTrue()
        ->and($hidden['label'])->toBe('Details')
        ->and($shown)->not->toHaveKey('hiddenLabel');
});

it('turns a step label back on without emitting a false', function () {
    expect(Step::make('Details')->hiddenLabel(false)->toNode()['props'])
        ->not->toHaveKey('hiddenLabel');
});

it('carries a step decoration set and its own column grid', function () {
    $props = Wizard::make([
        Step::make('Details')
            ->description('Say what it is for.')
            ->icon('circle-check')
            ->completedIcon('check')
            ->columns(2)
            ->schema([Text::make('x')]),
    ])->toNode()['children'][0]['props'];

    expect($props)->toMatchArray([
        'label' => 'Details',
        'description' => 'Say what it is for.',
        'icon' => 'circle-check',
        'completedIcon' => 'check',
        'columns' => 2,
    ]);
});

// The footer action customisers, and what a client gesture can honour.

it('reads only label and color off a customised footer control', function () {
    $props = Wizard::make(wizardSteps())
        ->nextAction(fn (Action $action): Action => $action->label('Continue'))
        ->previousAction(fn (Action $action): Action => $action->label('Go back')->color('gray'))
        ->toNode()['props'];

    expect((array) $props['nextAction'])->toBe(['label' => 'Continue'])
        ->and((array) $props['previousAction'])->toBe(['label' => 'Go back', 'color' => 'gray']);
});

it('defaults a footer control label to the translated chrome', function () {
    $props = Wizard::make(wizardSteps())
        ->nextAction(fn (Action $action): Action => $action->color('info'))
        ->toNode()['props'];

    expect((array) $props['nextAction'])->toBe(['label' => 'Next', 'color' => 'info']);
});

it('refuses a footer control that tries to navigate or submit', function () {
    expect(fn () => Wizard::make(wizardSteps())
        ->nextAction(fn (Action $action): Action => $action->url('/somewhere')))
        ->toThrow(InvalidArgumentException::class, 'cannot honour');

    expect(fn () => Wizard::make(wizardSteps())
        ->previousAction(fn (Action $action): Action => $action->action('/somewhere')))
        ->toThrow(InvalidArgumentException::class, 'cannot honour');
});

it('clears a footer customisation when passed null', function () {
    expect(Wizard::make(wizardSteps())
        ->nextAction(fn (Action $action): Action => $action->label('Continue'))
        ->nextAction(null)
        ->toNode()['props'])
        ->not->toHaveKey('nextAction');
});

// A wizard outside a form is legal.

it('serializes a wizard outside a form, which is a read-only stepper', function () {
    $envelope = Envelope::make(Wizard::make(wizardSteps())->skippable())->toArray();

    expect($envelope['schema']['type'])->toBe('wizard')
        ->and($envelope['schema']['props']['skippable'])->toBeTrue();
});

// Action::steps(), and which combinations are legal.

it('makes the steps the whole modal body, as exactly one wizard node', function () {
    $node = Action::make('Set up')->action('/setup')->steps(wizardSteps())->toNode();

    expect($node['children'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('wizard')
        ->and($node['children'][0]['children'])->toHaveCount(2);
});

it('inherits every form-modal guard rather than restating one', function () {
    expect(fn () => Action::make('Set up')->steps(wizardSteps())->toNode())
        ->toThrow(InvalidArgumentException::class, 'declares the action() it submits to');

    expect(fn () => Action::make('Set up')->url('/setup')->steps(wizardSteps()))
        ->toThrow(InvalidArgumentException::class, 'cannot also navigate with url()');

    expect(fn () => Action::make('Set up')->requiresConfirmation()->steps(wizardSteps()))
        ->toThrow(InvalidArgumentException::class, 'either a confirmation or a form modal');
});

it('refuses steps beside a schema, in either declaration order', function () {
    expect(fn () => Action::make('Set up')->action('/setup')
        ->schema([TextInput::make('name')])
        ->steps(wizardSteps()))
        ->toThrow(InvalidArgumentException::class, 'either steps() or schema()');

    expect(fn () => Action::make('Set up')->action('/setup')
        ->steps(wizardSteps())
        ->schema([TextInput::make('name')]))
        ->toThrow(InvalidArgumentException::class, 'either steps() or schema()');
});

it('refuses a second steps declaration', function () {
    expect(fn () => Action::make('Set up')->action('/setup')->steps(wizardSteps())->steps(wizardSteps()))
        ->toThrow(InvalidArgumentException::class, 'declares steps() once');
});

it('refuses extra footer actions on a wizard, where v5 silently drops them', function () {
    expect(fn () => Action::make('Set up')->action('/setup')
        ->steps(wizardSteps())
        ->extraModalFooterActions([Action::make('Help')->url('/help')])
        ->toNode())
        ->toThrow(InvalidArgumentException::class, 'wizard owns the modal footer');
});

it('accepts the modal capabilities a wizard leaves alone', function () {
    $node = Action::make('Set up')->action('/setup')
        ->steps(wizardSteps())
        ->modalHeading('Set up a project')
        ->modalContent([Text::make('This takes a minute.')])
        ->slideOver()
        ->prefill()
        ->keepOpen()
        ->toNode();

    $modal = (array) $node['props']['modal'];

    // modalContent rides the modal-content SLOT, so it cannot collide with the
    // wizard in children: the two legal bodies sit in different places.
    expect($modal)->toHaveKeys(['heading', 'slideOver', 'prefill', 'keepOpen'])
        ->and($node['slots']['modal-content'])->toHaveCount(1)
        ->and($node['children'][0]['type'])->toBe('wizard');
});

it('lets a bulk action carry steps too', function () {
    $node = BulkAction::make('Archive')->action('/archive')->steps(wizardSteps())->toNode();

    expect($node['type'])->toBe('bulk-action')
        ->and($node['children'][0]['type'])->toBe('wizard');
});

it('nests a wizard inside a form without either noticing', function () {
    $node = Form::make()->action('/projects')->schema([Wizard::make(wizardSteps())])->toNode();

    expect($node['children'][0]['type'])->toBe('wizard');
});

// The validate-only scoping, driven through a real FormRequest.

class WizardStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
            'invites' => ['array'],
            'invites.*' => ['email'],
            'seats' => ['required', 'integer', 'gte:min_seats'],
            'min_seats' => ['required', 'integer'],
        ];
    }
}

beforeEach(function () {
    Route::middleware(['web', HandlePrecognitiveRequests::class])
        ->post('/wizard-probe', fn (WizardStepRequest $request) => response()->noContent())
        ->name('wizard-probe');
});

function validateOnly(array $only, array $payload): TestResponse
{
    return test()->withHeaders([
        'Precognition' => 'true',
        'Precognition-Validate-Only' => implode(',', $only),
    ])->postJson('/wizard-probe', $payload);
}

it('runs only the scoped rules, so a later step cannot block an earlier one', function () {
    // Step one's field is valid; every later rule is unsatisfied and unscoped.
    validateOnly(['name'], ['name' => 'Apollo'])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');

    // The positive control: the same request scoped to the later step DOES fail,
    // so the 204 above is scoping rather than a validator that never ran.
    validateOnly(['seats', 'min_seats'], ['name' => 'Apollo'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['seats', 'min_seats']);
});

it('needs the name.* wildcard to reach a compound field child rule', function () {
    $payload = ['invites' => ['not-an-email']];

    // The parent name alone matches the rule key "invites" and never "invites.*", because the
    // server compares each rule key against an anchored regex. This is the mechanism behind
    // parent-level compound validation.
    validateOnly(['invites'], $payload)->assertNoContent();

    // Which is why a step's gate sends both patterns.
    validateOnly(['invites', 'invites.*'], $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['invites.0']);
});

it('sees the whole payload, so a cross-step rule still resolves', function () {
    // seats' rule references min_seats, which belongs to another step and is NOT
    // in scope. The validator reads request data rather than validated data, so
    // the comparison resolves either way.
    validateOnly(['seats'], ['seats' => 5, 'min_seats' => 3])->assertNoContent();

    validateOnly(['seats'], ['seats' => 2, 'min_seats' => 9])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['seats'])
        ->assertJsonMissingValidationErrors(['min_seats']);
});

it('runs every rule on the real submit, which is what reveals an earlier step', function () {
    test()->postJson('/wizard-probe', ['seats' => 5, 'min_seats' => 3])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name']);
});

// ---- the wizard's own label setters ----

it('puts its own submit and cancel words on the wire', function () {
    $node = Wizard::make(wizardSteps())
        ->submitLabel('Create it')
        ->cancelLabel('Not now')
        ->toNode();

    expect($node['props']['submitLabel'])->toBe('Create it')
        ->and($node['props']['cancelLabel'])->toBe('Not now');
});

it('emits neither word when neither is set, so the enclosure keeps labelling the button', function () {
    $props = Wizard::make(wizardSteps())->toNode()['props'];

    expect($props)->not->toHaveKey('submitLabel')
        ->and($props)->not->toHaveKey('cancelLabel');
});

it('resolves a closure label, like every other authoring string', function () {
    $node = Wizard::make(wizardSteps())
        ->submitLabel(fn (): string => 'Computed')
        ->toNode();

    expect($node['props']['submitLabel'])->toBe('Computed');
});

it('keeps the enclosing form\'s own submit label beside the wizard\'s, because the renderer decides which wins', function () {
    // Both words reach the wire. The precedence is the renderer's, which is what lets a wizard
    // that sets nothing keep drawing the form's word. A server that dropped one here would make
    // the contest unobservable.
    $node = Form::make('/projects')
        ->submitLabel('Create project')
        ->schema([Wizard::make(wizardSteps())->submitLabel('Create it')])
        ->toNode();

    expect($node['props']['submitLabel'])->toBe('Create project')
        ->and($node['children'][0]['props']['submitLabel'])->toBe('Create it');
});
