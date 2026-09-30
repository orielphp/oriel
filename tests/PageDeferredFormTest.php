<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Support\FormState;

// A layout container deferred inside a page form. The page withholds it exactly as it withholds
// one outside a form; what the form adds is that its own walks and its reactive pass must agree
// about fields the reader has not been sent yet.

/**
 * The status select is live, the review note reads a WITHHELD field, and the
 * archive reason inside the withheld section reads a field that is not.
 */
function dfmForm(): Form
{
    return Form::make('/projects/1')->schema([
        Select::make('status')
            ->options(['active' => 'Active', 'archived' => 'Archived'])
            ->default('active')
            ->live(),
        TextInput::make('review_note')
            ->visible(fn (Get $get): bool => (int) $get('budget') > 1000),
        Section::make('Budget')->key('budget')->deferLoading()->schema([
            TextInput::make('budget')->required()->default('1200'),
            TextInput::make('archive_reason')
                ->visible(fn (Get $get): bool => $get('status') === 'archived'),
        ]),
    ]);
}

class DeferredFormPage extends Page
{
    protected function content(): array
    {
        return [dfmForm()];
    }
}

const DFM_INERTIA = ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'];

/**
 * @return array<string, string>
 */
function dfmPartial(?string $loaded): array
{
    return [
        ...DFM_INERTIA,
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => 'envelope',
        ...($loaded === null ? [] : [Page::LOADED_HEADER => $loaded]),
    ];
}

/**
 * @param  array<string, mixed>  $form
 * @return list<string>
 */
function dfmNames(array $form): array
{
    $names = [];

    foreach ($form['children'] ?? [] as $child) {
        if (isset($child['props']['name'])) {
            $names[] = $child['props']['name'];
        }

        foreach (dfmNames($child) as $name) {
            $names[] = $name;
        }
    }

    return $names;
}

beforeEach(function (): void {
    Page::route('deferred-form', DeferredFormPage::class);
});

it('withholds a deferred section inside a page form on a full response', function (): void {
    $form = $this->get('/deferred-form', DFM_INERTIA)->assertOk()->json('props.envelope.schema.children.0');
    $section = $form['children'][2];

    expect($section['props']['withheld'])->toBe('visible')
        ->and($section)->not->toHaveKey('children')
        ->and($section['props']['heading'])->toBe('Budget')
        // The first render seeds the withheld field's default, so the note
        // reading it is shown.
        ->and(dfmNames($form))->toBe(['status', 'review_note']);
});

it('fills the section on a partial that names it, and keeps it withheld on one that does not', function (): void {
    $filled = $this->get('/deferred-form', dfmPartial('budget'))->assertOk()->json('props.envelope.schema.children.0');
    $withheld = $this->get('/deferred-form', dfmPartial('other'))->assertOk()->json('props.envelope.schema.children.0');

    expect(dfmNames($filled))->toBe(['status', 'review_note', 'budget'])
        ->and($filled['children'][2])->not->toHaveKey('props.withheld')
        ->and($withheld['children'][2]['props']['withheld'])->toBe('visible');
});

it('builds the arriving section against the posted state when the follow-up is the form\'s re-evaluation', function (): void {
    // Why the renderer sends a reactive form's follow-up as its re-evaluation:
    // a plain reload builds the section from the defaults, so a field the
    // reader's own state reveals inside it is missing.
    $reload = $this->get('/deferred-form', dfmPartial('budget'))->json('props.envelope.schema.children.0');
    $reevaluation = $this->post('/deferred-form/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['status' => 'archived', 'review_note' => ''], 'updated' => null, Page::REACTIVE_FORM_KEY => '/projects/1'],
    ], dfmPartial('budget'))->assertOk()->json('props.envelope.schema.children.0');

    expect(dfmNames($reload))->not->toContain('archive_reason')
        ->and(dfmNames($reevaluation))->toBe(['status', 'review_note', 'budget', 'archive_reason']);
});

it('answers a withheld field\'s default to $get on a re-evaluation that does not carry it', function (): void {
    // The reader has not been sent the budget, so the re-evaluation cannot post
    // it. Read as null, the note beside it would vanish on the first keystroke
    // anywhere in the form, although nothing the reader did touched the budget.
    $unsent = $this->post('/deferred-form/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['status' => 'archived', 'review_note' => ''], 'updated' => 'status', Page::REACTIVE_FORM_KEY => '/projects/1'],
    ], dfmPartial(null))->assertOk()->json('props.envelope.schema.children.0');

    // The control: once the reader holds the budget, their value decides.
    $sent = $this->post('/deferred-form/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['status' => 'archived', 'review_note' => '', 'budget' => '500'], 'updated' => 'status', Page::REACTIVE_FORM_KEY => '/projects/1'],
    ], dfmPartial('budget'))->assertOk()->json('props.envelope.schema.children.0');

    expect(dfmNames($unsent))->toBe(['status', 'review_note'])
        ->and($unsent['children'][2]['props']['withheld'])->toBe('visible')
        ->and(dfmNames($sent))->toBe(['status', 'budget', 'archive_reason']);
});

it('keeps a withheld section\'s fields in every walk the form runs on a submit', function (): void {
    // The validation, savable and declared walks read the server's tree, which
    // withholding never touches, so a submit that arrives without the section's
    // fields is refused rather than trusted (the renderer holds it until they
    // arrive; this is the server's half of that answer).
    $request = Request::create('/projects/1', 'POST', ['status' => 'active']);
    $form = dfmForm();
    $rules = $form->getValidationRules($request);

    expect($rules)->toHaveKey('budget')
        ->and(Validator::make($request->all(), $rules)->errors()->keys())->toBe(['budget'])
        ->and(dfmForm()->savableFieldNames())->toContain('budget')
        ->and(dfmForm()->declaredFieldNames())->toContain('archive_reason');
});

it('refuses a field name a withheld section shares with the rest of the form', function (): void {
    $form = Form::make('/x')->schema([
        TextInput::make('budget'),
        Section::make('Budget')->key('budget')->deferLoading()->schema([TextInput::make('budget')]),
    ]);

    expect(fn () => $form->toNode())->toThrow(LogicException::class, 'budget');
});

it('accepts every layout that defers outside a form inside one too', function (): void {
    $form = Form::make('/x')->schema([
        Grid::make(2)->key('grid')->deferLoading()->schema([TextInput::make('a')]),
        Tabs::make('Detail')->tabs([
            Tab::make('Overview')->schema([TextInput::make('b')]),
            Tab::make('Notes')->deferLoading()->schema([TextInput::make('c')]),
        ]),
    ]);

    expect($form->toNode()['children'])->toHaveCount(2);
});

// A wizard step defers as a tab does: it keeps its label, its key and its slots and sends its fields
// when the renderer names it.
function dfmWizardForm(): Form
{
    return Form::make('/orders')->schema([
        Wizard::make([
            Step::make('Account')->schema([TextInput::make('email')->required()]),
            Step::make('Billing')->deferLoading()->schema([TextInput::make('card')->required(), TextInput::make('vat')]),
            Step::make('Confirm')->schema([TextInput::make('note')]),
        ]),
    ]);
}

class DeferredWizardPage extends Page
{
    protected function content(): array
    {
        return [dfmWizardForm()];
    }
}

it('withholds a deferred wizard step on a full response and fills it on the partial that names it', function (): void {
    Page::route('wizard-defer', DeferredWizardPage::class);

    $full = $this->get('/wizard-defer', DFM_INERTIA)->assertOk()->json('props.envelope.schema.children.0.children.0');
    $filled = $this->get('/wizard-defer', dfmPartial('billing'))->assertOk()->json('props.envelope.schema.children.0.children.0');
    $other = $this->get('/wizard-defer', dfmPartial('other'))->assertOk()->json('props.envelope.schema.children.0.children.0');

    expect($full['children'][1]['key'])->toBe('billing')
        ->and($full['children'][1]['props']['withheld'])->toBe('visible')
        ->and($full['children'][1]['props']['label'])->toBe('Billing')
        ->and($full['children'][1])->not->toHaveKey('children')
        ->and($full['children'][0]['children'])->toHaveCount(1)
        ->and($full['children'][2]['children'])->toHaveCount(1)
        ->and($filled['children'][1])->toHaveKey('children')
        ->and($filled['children'][1]['props'])->not->toHaveKey('withheld')
        ->and($other['children'][1]['props']['withheld'])->toBe('visible');
});

it('keeps a withheld step\'s fields in the rules a submit runs', function (): void {
    $rules = dfmWizardForm()->getValidationRules(Request::create('/', 'POST', []));

    expect($rules)->toHaveKeys(['email', 'card', 'vat']);
});

it('draws the step chrome the same whether or not the step is withheld', function (): void {
    $node = fn (bool $withhold): array => tap(
        Step::make('Billing')->description('Card and VAT')->icon('credit-card')->deferLoading()->schema([TextInput::make('card')]),
        fn (Step $step) => $withhold ? $step->withhold() : null,
    )->toNode();

    expect($node(true)['props'])->toBe([...$node(false)['props'], 'withheld' => 'visible']);
});

it('still refuses a step deferring inside a repeater item or a builder block', function (Closure $field, string $message): void {
    expect(fn () => Form::make('/x')->schema([$field(Wizard::make([Step::make('Billing')->deferLoading()->schema([TextInput::make('card')])]))])->toNode())
        ->toThrow(LogicException::class, $message);
})->with([
    'repeater item' => [fn (Wizard $wizard) => Repeater::make('items')->schema([$wizard]), 'A Step inside a repeater item calls deferLoading()'],
    'builder block' => [fn (Wizard $wizard) => Builder::make('content')->blocks([Block::make('paragraph')->schema([$wizard])]), 'A Step inside a builder block calls deferLoading()'],
]);

it('still refuses a layout deferring inside a step, deferred or not', function (bool $stepDefers): void {
    $step = Step::make('Details')->schema([Section::make('More')->key('more')->deferLoading()->schema([TextInput::make('name')])]);

    expect(fn () => Form::make('/x')->schema([Wizard::make([$stepDefers ? $step->deferLoading() : $step])])->toNode())
        ->toThrow(LogicException::class, 'A Section inside a wizard step calls deferLoading()');
})->with([true, false]);

it('refuses a container deferring inside a repeater item, a builder block or a wizard step', function (Closure $field, string $message): void {
    expect(fn () => Form::make('/x')->schema([$field()])->toNode())
        ->toThrow(LogicException::class, $message);
})->with([
    'repeater item' => [
        fn () => Repeater::make('items')->schema([Section::make('Item')->key('item')->deferLoading()->schema([TextInput::make('title')])]),
        'A Section inside a repeater item calls deferLoading()',
    ],
    'builder block' => [
        fn () => Builder::make('content')->blocks([
            Block::make('paragraph')->schema([Grid::make(1)->key('para')->deferLoading()->schema([TextInput::make('text')])]),
        ]),
        'A Grid inside a builder block calls deferLoading()',
    ],
    'wizard step' => [
        fn () => Wizard::make([
            Step::make('Details')->schema([Section::make('More')->key('more')->deferLoading()->schema([TextInput::make('name')])]),
        ]),
        'A Section inside a wizard step calls deferLoading()',
    ],
]);

// A form inside a withheld container first serializes on the follow-up, so the page refuses an
// item deferral on the full response rather than as a 500 later.
it('refuses an item deferral on the full response even when the form sits inside a withheld container', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [
                Section::make('Outer')->key('outer')->deferLoading()->schema([
                    Form::make('/save')->schema([
                        Repeater::make('items')->schema([Section::make('Item')->key('item')->deferLoading()->schema([TextInput::make('title')])]),
                    ]),
                ]),
            ];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))->toThrow(LogicException::class, 'inside a repeater item');
});

// ---------------------------------------------------------------------------
// Row seeds, dotted seeds, writes into a withheld section, and the refusals
// ---------------------------------------------------------------------------

/**
 * A repeater inside a deferred section, whose row condition reads the row's
 * own kind. The seed row is "hours", so the seed alone would ask for a rate.
 */
function dfmLinesForm(): Form
{
    return Form::make('/invoices/1')->schema([
        Section::make('Lines')->key('lines')->deferLoading()->schema([
            Repeater::make('items')->schema([
                Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
                TextInput::make('rate')
                    ->visible(fn (Get $get): bool => $get('kind') === 'hours')
                    ->required(fn (Get $get): bool => $get('kind') === 'hours'),
            ]),
        ]),
    ])->fill(['items' => [['kind' => 'hours', 'rate' => '']]]);
}

// A flat seed path is read before a nested posted one, so a repeater's seeded rows must not sit
// beside the posted rows, or every row condition answers from the seed, in validation too.
it('lets posted repeater rows decide their own conditions, in validation as in a re-evaluation', function (): void {
    $bypass = Request::create('/invoices/1', 'POST', ['items' => [['kind' => 'hours', 'rate' => '']]]);
    $falseError = Request::create('/invoices/1', 'POST', ['items' => [['kind' => 'fixed']]]);

    $seededFixed = Form::make('/invoices/1')->schema([
        Section::make('Lines')->key('lines')->deferLoading()->schema([
            Repeater::make('items')->schema([
                Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->live(),
                TextInput::make('rate')->required(fn (Get $get): bool => $get('kind') === 'hours'),
            ]),
        ]),
    ])->fill(['items' => [['kind' => 'fixed']]]);

    expect(array_keys(Validator::make($bypass->all(), $seededFixed->getValidationRules($bypass))->errors()->toArray()))->toBe(['items.0.rate'])
        ->and(Validator::make($falseError->all(), dfmLinesForm()->getValidationRules($falseError))->errors()->keys())->toBe([]);
});

// A dotted field name inside a deferred section must be matched, or its seed never stands in.
it('stands a dotted field\'s seed in when a re-evaluation does not carry it', function (): void {
    $form = Form::make('/x')->reactive('/x/_oriel/reactive')->schema([
        Select::make('status')->options(['a' => 'A', 'b' => 'B'])->default('a')->live(),
        TextInput::make('note')->visible(fn (Get $get): bool => $get('meta.code') === 'X'),
        Section::make('Meta')->key('meta')->deferLoading()->schema([TextInput::make('meta.code')->default('X')]),
    ])->state(FormState::make(['status' => 'b'], 'status'));

    expect(dfmNames($form->toNode()))->toContain('note');
});

class DeferredFormSetPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/projects/1')->schema([
                Select::make('status')
                    ->options(['active' => 'Active', 'done' => 'Done'])
                    ->default('active')
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('budget', '0')),
                Section::make('Budget')->key('budget')->deferLoading()->schema([
                    TextInput::make('budget')->default('1200'),
                ]),
            ]),
        ];
    }
}

// A $set into a field whose section has not arrived names the path in reactiveWrites. The section
// must then be sent with the written value, or the value goes nowhere and the section later
// arrives at its default.
it('sends a withheld section whose field a $set wrote, carrying the written value', function (): void {
    Page::route('deferred-form-set', DeferredFormSetPage::class);

    $form = $this->post('/deferred-form-set/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['status' => 'done'], 'updated' => 'status', Page::REACTIVE_FORM_KEY => '/projects/1'],
    ], dfmPartial(null))->assertOk()->json('props.envelope.schema.children.0');

    expect($form['props']['reactiveWrites'])->toBe(['budget'])
        ->and($form['children'][1])->not->toHaveKey('props.withheld')
        ->and($form['children'][1]['children'][0]['props']['default'])->toBe('0');
});

class DeferredFormSetControlPage extends Page
{
    protected function content(): array
    {
        return [
            Form::make('/x')->schema([
                Select::make('status')->options(['a' => 'A', 'b' => 'B'])->live()->afterStateUpdated(fn (Set $set) => $set('other', 'y')),
                TextInput::make('other'),
                Section::make('Budget')->key('budget')->deferLoading()->schema([TextInput::make('budget')]),
            ]),
        ];
    }
}

it('keeps a section withheld when the $set wrote nowhere inside it', function (): void {
    // The control for the test above: only a write INTO the section sends it.
    Page::route('deferred-form-set-control', DeferredFormSetControlPage::class);

    $form = $this->post('/deferred-form-set-control/'.Page::REACTIVE_SEGMENT, [
        Page::REACTIVE_KEY => ['state' => ['status' => 'b'], 'updated' => 'status', Page::REACTIVE_FORM_KEY => '/x'],
    ], dfmPartial(null))->assertOk()->json('props.envelope.schema.children.0');

    expect($form['props']['reactiveWrites'])->toBe(['other'])
        ->and($form['children'][2]['props']['withheld'])->toBe('visible');
});

// An option form rides its select's slots and the page pass reaches it, so a deferred container
// there would be withheld inside a modal mounted outside the page, where nothing could ask for it.
it('refuses a container deferring inside a select\'s option form', function (): void {
    $form = Form::make('/x')->schema([
        Select::make('team_id')->options(['1' => 'Platform'])
            ->createOptionForm([Section::make('More')->key('more')->deferLoading()->schema([TextInput::make('name')])])
            ->createOptionUrl('/teams'),
    ]);

    expect(fn () => $form->toNode())->toThrow(LogicException::class, 'A Section inside an option form calls deferLoading()');
});

// The action's refusal must come first: if the page pass registered a container inside an action's
// modal schema before the action refused it, a keyless one would report its missing key, and
// adding the key would then produce the refusal.
it('reports the modal refusal, not a missing key, for a keyless container in a modal inside a form', function (): void {
    $page = new class extends Page
    {
        protected function content(): array
        {
            return [
                Form::make('/x')->schema([
                    TextInput::make('name'),
                    Action::make('Edit')->action('/edit')->schema([
                        Section::make('Details')->deferLoading()->schema([TextInput::make('code')]),
                    ]),
                ]),
            ];
        }
    };

    expect(fn () => invokePage($page, inertiaRequest()))->toThrow(LogicException::class, 'inside a modal action schema calls deferLoading()');
});
