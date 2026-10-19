<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\CompilableRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\In;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Currency;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\Slider;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

// Validation composition. The schema is a rules source the application's FormRequest composes; the
// FormRequest stays the authority and wins per key. A hidden field derives `exclude`, evaluated
// server side from the posted values, which keeps the "a form may never hide a validation failure"
// contract once required() is a rule.

function composedRequest(array $body): Request
{
    return Request::create('/account', 'POST', $body);
}

/** A branch per account type, and a per-row condition. */
function accountForm(): Form
{
    return Form::make('/account')->schema([
        Select::make('type')->options(['individual' => 'Individual', 'company' => 'Company'])->required(),
        TextInput::make('company_name')->label('Company name')->required()
            ->visible(fn (Get $get): bool => $get('type') === 'company'),
        TextInput::make('full_name')->label('Full name')->required()
            ->visible(fn (Get $get): bool => $get('type') === 'individual'),
        Repeater::make('lines')->maxItems(6)->schema([
            Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed']),
            TextInput::make('hours')->label('Hours')->required()->rules(['numeric'])
                ->visible(fn (Get $get): bool => $get('kind') === 'hours'),
            TextInput::make('rate'),
        ]),
    ]);
}

// ---- the field-level source, v5's assembly order ----

it('derives nullable for an unconstrained field and required first for a required one', function (): void {
    expect(TextInput::make('a')->getValidationRules())->toBe(['nullable'])
        ->and(TextInput::make('a')->required()->getValidationRules())->toBe(['required'])
        ->and(TextInput::make('a')->required(false)->getValidationRules())->toBe(['nullable']);
});

it('appends declared rules after the required slot, exploding a pipe string and honouring a false condition', function (): void {
    $field = TextInput::make('a')->required()
        ->rules('string|max:5')
        ->rule('alpha', condition: false)
        ->rules(['starts_with:x'], condition: fn (): bool => true);

    expect($field->getValidationRules())->toBe(['required', 'string', 'max:5', 'starts_with:x']);
});

it('treats a Closure rule as a resolver whose return is the rule, list or single', function (): void {
    $field = TextInput::make('a')
        ->rules(fn (): array => ['string', 'max:3'])
        ->rule(fn (): string => 'alpha');

    expect($field->getValidationRules())->toBe(['nullable', 'string', 'max:3', 'alpha']);
});

it('refuses an empty rule string and an empty message key at construction', function (): void {
    expect(fn () => TextInput::make('a')->rules('string||max:3'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => TextInput::make('a')->validationMessages(['' => 'x']))->toThrow(InvalidArgumentException::class);
});

it('derives min and max from the length tuners, as v5 does', function (): void {
    expect(TextInput::make('a')->minLength(2)->maxLength(9)->getValidationRules())->toBe(['nullable', 'min:2', 'max:9']);
});

it('derives an in rule from a declared option list, per value for a multi-valued field, and none for async options', function (): void {
    $single = Select::make('a')->options(['x' => 'X', 'y' => 'Y'])->getValidationRules();
    $multiple = Select::make('a')->options(['x' => 'X'])->multiple();
    $list = CheckboxList::make('a')->options(['x' => 'X', 'y' => 'Y']);
    $radio = Radio::make('a')->options(['x' => 'X'])->getValidationRules();

    expect($single)->toHaveCount(2)->and($single[1])->toBeInstanceOf(In::class)
        ->and((string) $single[1])->toBe('in:"x","y"')
        ->and($multiple->getValidationRules())->toBe(['nullable', 'array'])
        ->and($multiple->getNestedRecursiveValidationRules())->toHaveCount(1)
        ->and($list->getNestedRecursiveValidationRules()[0])->toBeInstanceOf(In::class)
        ->and($radio[1])->toBeInstanceOf(In::class)
        ->and(Select::make('a')->optionsUrl('/opts')->getValidationRules())->toBe(['nullable'])
        // A static list beside an async source is a partial list, so it whitelists nothing; the
        // FormRequest's exists/in carries that case.
        ->and(Select::make('a')->options(['x' => 'X'])->optionsUrl('/opts')->getValidationRules())->toBe(['nullable'])
        ->and(Select::make('a')->options(['x' => 'X'])->getSearchResultsUsing(fn (): array => [])->getValidationRules())->toBe(['nullable']);
});

it('emits nested recursive rules for each value of an array field', function (): void {
    expect(TagsInput::make('skills')->nestedRecursiveRules('string|distinct')->getNestedRecursiveValidationRules())
        ->toBe(['string', 'distinct']);
});

it('defaults the validation attribute to the lowercased label and honours an explicit one', function (): void {
    expect(TextInput::make('company_name')->label('Company name')->getValidationAttribute())->toBe('company name')
        ->and(TextInput::make('a')->label('Name')->validationAttribute('who to bill')->getValidationAttribute())->toBe('who to bill')
        ->and(TextInput::make('a')->getValidationAttribute())->toBeNull();
});

it('keeps custom messages keyed by rule and drops an empty one', function (): void {
    expect(TextInput::make('a')->validationMessages(['required' => 'Say who.', 'max' => fn (): string => ''])->getValidationMessages())
        ->toBe(['required' => 'Say who.']);
});

it('puts nothing new on the wire: rules, attributes and messages never serialize', function (): void {
    $node = TextInput::make('a')->required()->rules(['string'])->validationAttribute('x')->validationMessages(['required' => 'm'])->dehydrated(false)->toNode();

    expect($node)->toBe(['type' => 'text-input', 'props' => ['name' => 'a', 'required' => true]]);
});

// ---- the form-level walk and the exclusion ----

it('derives exclude for the hidden branch and rules for the visible one, from the posted values', function (): void {
    $company = accountForm()->getValidationRules(composedRequest(['type' => 'company']));

    expect($company['company_name'])->toBe(['required'])
        ->and($company['full_name'])->toBe(['exclude'])
        ->and($company['type'][0])->toBe('required')
        ->and($company['type'][1])->toBeInstanceOf(In::class)
        ->and($company['lines'])->toBe(['nullable', 'array', 'max:6'])
        ->and($company['lines.*'])->toBeInstanceOf(CompilableRules::class);

    // The positive control: the other branch flips both verdicts.
    $individual = accountForm()->getValidationRules(composedRequest(['type' => 'individual']));

    expect($individual['company_name'])->toBe(['exclude'])
        ->and($individual['full_name'])->toBe(['required']);
});

it('never lets a derived required land on a hidden field, at the raw error bag', function (): void {
    $payload = ['type' => 'company', 'company_name' => '', 'lines' => []];
    $form = accountForm();

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect($validator->fails())->toBeTrue()
        ->and(array_keys($validator->errors()->toArray()))->toBe(['company_name'])
        ->and($validator->errors()->has('full_name'))->toBeFalse();
});

it('excludes every field beneath a hidden container, and needs no reactive endpoint to do so', function (): void {
    $form = Form::make('/x')->schema([
        Toggle::make('billing'),
        Section::make('Billing')->visible(fn (Get $get): bool => $get('billing') === true)->schema([
            TextInput::make('card')->required(),
            TextInput::make('holder'),
        ]),
    ]);

    $off = $form->getValidationRules(composedRequest(['billing' => false]));
    $on = Form::make('/x')->schema([
        Toggle::make('billing'),
        Section::make('Billing')->visible(fn (Get $get): bool => $get('billing') === true)->schema([
            TextInput::make('card')->required(),
        ]),
    ])->getValidationRules(composedRequest(['billing' => true]));

    expect($off['card'])->toBe(['exclude'])->and($off['holder'])->toBe(['exclude'])
        ->and($on['card'])->toBe(['required']);
});

it('derives exclude for a dehydrated(false) field and drops it from the non-navigating save', function (): void {
    $form = Form::make('/x')
        ->saveUsing('/x/save')->saveWithoutAuthorization()
        ->schema([
            TextInput::make('password')->required()->rules(['confirmed'])->savesOnChange(),
            TextInput::make('password_confirmation')->dehydrated(false),
        ]);

    $rules = $form->getValidationRules(composedRequest(['password' => 'a', 'password_confirmation' => 'b']));

    expect($rules['password_confirmation'])->toBe(['exclude'])
        ->and(Validator::make(['password' => 'a', 'password_confirmation' => 'b'], $rules)->errors()->has('password'))->toBeTrue()
        ->and($form->savableFieldNames())->toBe(['password'])
        ->and($form->declaredFieldNames())->toBe(['password', 'password_confirmation']);
});

it('lets a required() Closure and a rule Closure read another field on the posted state', function (): void {
    $form = Form::make('/x')->schema([
        Select::make('type')->options(['a' => 'A', 'b' => 'B']),
        TextInput::make('code')->required(fn (Get $get): bool => $get('type') === 'a')
            ->rule(fn (Get $get): ?string => $get('type') === 'a' ? 'size:4' : null),
    ]);

    expect($form->getValidationRules(composedRequest(['type' => 'a']))['code'])->toBe(['required', 'size:4'])
        ->and(Form::make('/x')->schema([
            Select::make('type')->options(['a' => 'A', 'b' => 'B']),
            TextInput::make('code')->required(fn (Get $get): bool => $get('type') === 'a'),
        ])->getValidationRules(composedRequest(['type' => 'b']))['code'])->toBe(['nullable']);
});

// ---- item fields: wildcard key, per-row compile, concrete error keys ----

it('compiles repeater item rules per submitted row and reports the failure under the row it came from', function (): void {
    $payload = ['type' => 'individual', 'full_name' => 'Ada', 'lines' => [
        ['kind' => 'hours', 'hours' => '', 'rate' => '1'],
        ['kind' => 'fixed', 'hours' => '', 'rate' => '2'],
        ['kind' => 'hours', 'hours' => 'x', 'rate' => '3'],
    ]];
    $form = accountForm();

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)), $form->getValidationMessages(composedRequest($payload)), $form->getValidationAttributes(composedRequest($payload)));
    $errors = $validator->errors()->toArray();

    // Row 0 (hours, empty) fails required; row 2 (hours, 'x') fails numeric; row 1
    // (fixed) is HIDDEN for its hours field and derives nothing, which is the
    // absence the design exists to guarantee, beside its two positive controls.
    expect(array_keys($errors))->toBe(['lines.0.hours', 'lines.2.hours'])
        ->and($errors['lines.0.hours'][0])->toBe('The hours field is required.')
        ->and($validator->errors()->has('lines.1.hours'))->toBeFalse();
});

it('drops a hidden row field from the validated data while keeping its visible siblings', function (): void {
    $payload = ['type' => 'individual', 'full_name' => 'Ada', 'lines' => [
        ['kind' => 'hours', 'hours' => '3', 'rate' => '1'],
        ['kind' => 'fixed', 'hours' => 'forged', 'rate' => '2'],
    ]];
    $form = accountForm();

    $validated = Validator::make($payload, $form->getValidationRules(composedRequest($payload)))->validated();

    expect($validated['lines'][0])->toBe(['kind' => 'hours', 'hours' => '3', 'rate' => '1'])
        ->and($validated['lines'][1])->toBe(['kind' => 'fixed', 'rate' => '2']);
});

it('keys item attributes and messages under the wildcard path, which Laravel resolves back from the row', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('lines')->schema([
            TextInput::make('hours')->label('Hours')->required()->validationAttribute('hours worked')->validationMessages(['required' => 'Say how many hours.']),
        ]),
    ]);
    $request = composedRequest(['lines' => [['hours' => '']]]);

    expect($form->getValidationAttributes($request))->toBe(['lines.*.hours' => 'hours worked'])
        ->and($form->getValidationMessages($request))->toBe(['lines.*.hours.required' => 'Say how many hours.']);

    $validator = Validator::make(['lines' => [['hours' => '']]], $form->getValidationRules($request), $form->getValidationMessages($request), $form->getValidationAttributes($request));

    expect($validator->errors()->first('lines.0.hours'))->toBe('Say how many hours.');
});

it('validates each value of a simple repeater as the element itself', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('emails')->simple(TextInput::make('email')->label('Email')->required()->rules(['email'])),
    ]);
    $payload = ['emails' => ['a@x.io', 'not-an-email']];

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect(array_keys($validator->errors()->toArray()))->toBe(['emails.1']);
});

it('compiles a builder block by its type, requires a declared type, and validates each block on its own shape', function (): void {
    $form = Form::make('/x')->schema([
        Builder::make('content')->blocks([
            Block::make('heading')->schema([TextInput::make('text')->required(), Select::make('level')->options(['2' => 'H2', '3' => 'H3'])]),
            Block::make('paragraph')->schema([TextInput::make('body')->required()]),
        ]),
    ]);
    $payload = ['content' => [
        ['type' => 'heading', 'data' => ['text' => '', 'level' => '9']],
        ['type' => 'paragraph', 'data' => ['body' => 'ok']],
        ['type' => 'rogue', 'data' => ['anything' => 'goes']],
    ]];

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect(array_keys($validator->errors()->toArray()))->toBe(['content.0.data.text', 'content.0.data.level', 'content.2.type']);
});

it('collects attributes for every declared block under the builder wildcard path', function (): void {
    $form = Form::make('/x')->schema([
        Builder::make('content')->blocks([
            Block::make('heading')->schema([TextInput::make('text')->label('Heading text')]),
            Block::make('quote')->schema([TextInput::make('quote')->label('Quote')]),
        ]),
    ]);

    expect($form->getValidationAttributes(composedRequest([])))
        ->toBe(['content.*.data.text' => 'heading text', 'content.*.data.quote' => 'quote']);
});

// ---- edge cases, each pinned where it bit ----

it('evaluates the exclusion against the data the validator validates when a request overrides validationData()', function (): void {
    $request = new class(['company_name' => '']) extends FormRequest
    {
        /** @param  array<string, mixed>  $body */
        public function __construct(array $body)
        {
            parent::__construct(request: $body);
            $this->setMethod('POST');
        }

        /** @return array<string, mixed> */
        public function validationData(): array
        {
            return [...$this->all(), 'type' => 'company'];
        }
    };

    // The body says nothing about the type; validationData() says company. The
    // walk must follow validationData(), or company_name would be excluded while
    // the validator validated the company branch.
    expect(accountForm()->getValidationRules($request)['company_name'])->toBe(['required']);
});

it('answers a second request against the same form from the second body, not the first', function (): void {
    $form = Form::make('/x')->schema([
        Select::make('type')->options(['a' => 'A', 'b' => 'B']),
        TextInput::make('code')->required(fn (Get $get): bool => $get('type') === 'a'),
    ]);

    $first = Request::create('/x', 'POST', ['type' => 'a']);
    expect($form->getValidationRules($first)['code'])->toBe(['required']);
    unset($first);
    gc_collect_cycles();

    // PHP recycles object ids, so a memo keyed on the id would replay the first
    // body here. Twenty fresh requests make a recycled id near certain.
    foreach (range(1, 20) as $_) {
        $next = Request::create('/x', 'POST', ['type' => 'b']);
        expect($form->getValidationRules($next)['code'])->toBe(['nullable']);
        unset($next);
    }
});

it('derives array for a multi-valued field so a forged scalar cannot slip past its per-value whitelist', function (): void {
    $form = Form::make('/x')->schema([
        CheckboxList::make('perms')->options(['read' => 'Read', 'write' => 'Write']),
        Select::make('tags')->multiple()->options(['a' => 'A']),
        TagsInput::make('skills')->nestedRecursiveRules(['string']),
    ]);
    $payload = ['perms' => 'admin', 'tags' => 'root', 'skills' => 'x'];

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect(array_keys($validator->errors()->toArray()))->toBe(['perms', 'tags', 'skills'])
        ->and($validator->errors()->first('perms'))->toBe('The perms field must be an array.');

    // Positive control: honest lists pass and an undeclared member is refused.
    $honest = ['perms' => ['read'], 'tags' => ['a'], 'skills' => ['php']];
    expect(Validator::make($honest, $form->getValidationRules(composedRequest($honest)))->passes())->toBeTrue()
        ->and(Validator::make(['perms' => ['admin']], Form::make('/x')->schema([CheckboxList::make('perms')->options(['read' => 'Read'])])->getValidationRules(composedRequest(['perms' => ['admin']])))->errors()->has('perms.0'))->toBeTrue();
});

it('refuses a forged scalar row with a 422 instead of letting the owner key vanish', function (): void {
    $payload = ['type' => 'individual', 'full_name' => 'Ada', 'lines' => ['a', ['kind' => 'fixed', 'rate' => '1']]];
    $form = accountForm();

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect($validator->errors()->first('lines.0'))->toBe('The lines.0 field must be an array.')
        ->and($validator->errors()->has('lines.1'))->toBeFalse();
});

it('compiles nothing for a row past maxItems, leaving the owner max rule to report the flood', function (): void {
    $rows = array_fill(0, 40, ['kind' => 'hours', 'hours' => '', 'rate' => '1']);
    $payload = ['type' => 'individual', 'full_name' => 'Ada', 'lines' => $rows];
    $form = accountForm();

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));
    $keys = array_keys($validator->errors()->toArray());

    // Rows 0..5 compiled (six required failures); rows 6..39 compiled to nothing;
    // the owner's max:6 is the one message about the flood.
    expect($keys)->toContain('lines', 'lines.0.hours', 'lines.5.hours')
        ->and($keys)->not->toContain('lines.6.hours', 'lines.39.hours')
        ->and($validator->errors()->first('lines'))->toBe('The lines field must not have more than 6 items.');
});

it('does not let a disabled or dehydrated field\'s posted value decide a condition', function (): void {
    $disabled = fn (): Form => Form::make('/x')->schema([
        Select::make('plan')->options(['free' => 'Free', 'team' => 'Team'])->default('team')->disabled(),
        TextInput::make('seats')->required()->visible(fn (Get $get): bool => $get('plan') === 'team'),
    ]);
    $dehydrated = fn (): Form => Form::make('/x')->schema([
        Select::make('plan')->options(['free' => 'Free', 'team' => 'Team'])->default('team')->dehydrated(false),
        TextInput::make('seats')->required()->visible(fn (Get $get): bool => $get('plan') === 'team'),
    ]);

    // The client says "free" to hide seats; the server reads the field's own
    // default instead, because a value the reader cannot write cannot decide.
    expect($disabled()->getValidationRules(composedRequest(['plan' => 'free']))['seats'])->toBe(['required'])
        ->and($dehydrated()->getValidationRules(composedRequest(['plan' => 'free']))['seats'])->toBe(['required']);

    // Positive control: a writable plan decides as posted.
    expect(Form::make('/x')->schema([
        Select::make('plan')->options(['free' => 'Free', 'team' => 'Team'])->default('team'),
        TextInput::make('seats')->required()->visible(fn (Get $get): bool => $get('plan') === 'team'),
    ])->getValidationRules(composedRequest(['plan' => 'free']))['seats'])->toBe(['exclude']);
});

it('applies the same trust line to a disabled field inside a row', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('lines')->schema([
            Select::make('kind')->options(['hours' => 'Hours', 'fixed' => 'Fixed'])->default('hours')->disabled(),
            TextInput::make('hours')->required()->visible(fn (Get $get): bool => $get('kind') === 'hours'),
        ]),
    ]);
    $payload = ['lines' => [['kind' => 'fixed', 'hours' => '']]];

    $validator = Validator::make($payload, $form->getValidationRules(composedRequest($payload)));

    expect($validator->errors()->has('lines.0.hours'))->toBeTrue();
});

it('refuses a nested recursive rule on a repeater or builder at construction', function (): void {
    expect(fn () => Repeater::make('lines')->nestedRecursiveRules(['array']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Builder::make('content')->nestedRecursiveRule('array'))->toThrow(InvalidArgumentException::class);
});

it('refuses to serialize a form that has answered a validation call', function (): void {
    $form = Form::make('/x')->schema([TextInput::make('secret')->default('server-default')]);
    $form->getValidationRules(composedRequest(['secret' => 'CLIENT-FORGED']));

    expect($form->isConsumedByValidation())->toBeTrue()
        ->and(fn () => $form->toNode())->toThrow(LogicException::class);
});

it('refuses two builder blocks that share a field name under different labels, and allows a shared label', function (): void {
    expect(fn () => Builder::make('content')->blocks([
        Block::make('heading')->schema([TextInput::make('text')->label('Heading text')]),
        Block::make('quote')->schema([TextInput::make('text')->label('Quote text')]),
    ]))->toThrow(InvalidArgumentException::class);

    expect(Builder::make('content')->blocks([
        Block::make('heading')->schema([TextInput::make('text')->label('Text')]),
        Block::make('quote')->schema([TextInput::make('text')->label('Text')]),
    ]))->toBeInstanceOf(Builder::class);
});

it('lets a Radio boolean() accept a JSON false beside the boolean rule it recommends', function (): void {
    $form = Form::make('/x')->schema([Radio::make('active')->boolean()->rules(['boolean'])]);

    expect(Validator::make(['active' => false], $form->getValidationRules(composedRequest(['active' => false])))->passes())->toBeTrue()
        // Positive control: a plain option list still whitelists.
        ->and(Validator::make(['kind' => 'x'], Form::make('/x')->schema([Radio::make('kind')->options(['a' => 'A'])])->getValidationRules(composedRequest(['kind' => 'x'])))->fails())->toBeTrue();
});

it('refuses two fields sharing one name, at validation and at serialization', function (): void {
    $form = fn (): Form => Form::make('/x')->schema([
        TextInput::make('a')->required()->label('First'),
        Section::make('S')->schema([TextInput::make('a')->rules(['email'])->label('Second')]),
    ]);

    expect(fn () => $form()->getValidationRules(composedRequest([])))->toThrow(LogicException::class)
        ->and(fn () => $form()->toNode())->toThrow(LogicException::class);
});

it('excludes a disabled field, which v5 validates without saving, and reads a field placed in a named slot', function (): void {
    $form = Form::make('/x')->schema([
        TextInput::make('code')->required()->disabled(),
        Section::make('S')->footer([TextInput::make('note')->required()]),
    ]);

    $rules = $form->getValidationRules(composedRequest([]));

    expect($rules['code'])->toBe(['exclude'])->and($rules['note'])->toBe(['required']);
});

it('keys a simple repeater\'s attribute under its wildcard and derives min from minItems', function (): void {
    $form = Form::make('/x')->schema([
        Repeater::make('emails')->minItems(2)->simple(TextInput::make('email')->label('Email')->validationAttribute('address')),
    ]);
    $request = composedRequest(['emails' => ['a']]);

    expect($form->getValidationRules($request)['emails'])->toBe(['nullable', 'array', 'min:2'])
        ->and($form->getValidationAttributes($request))->toBe(['emails.*' => 'address']);
});

it('leaves a select\'s option-modal form out of the parent form\'s rules and its name space', function (): void {
    $form = Form::make('/x')->schema([
        TextInput::make('name')->required(),
        Select::make('owner_id')->options(['1' => 'Ada'])
            ->createOptionForm([TextInput::make('name')->required(), TextInput::make('email')->required()])
            ->createOptionUrl('/owners'),
    ]);

    $rules = $form->getValidationRules(composedRequest(['name' => '']));

    // The modal's name and email post to the option route, never with this form,
    // so they neither collide with the form's own name nor derive rules here.
    expect($rules)->toHaveKeys(['name', 'owner_id'])->not->toHaveKey('email')
        ->and($rules['name'])->toBe(['required']);
});

// ---- the request-side half: composition and who wins ----

final class ComposedAccountRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return accountForm();
    }

    /** @return array<string, mixed> */
    protected function ownRules(): array
    {
        // The request's own word on two keys: a rule the schema cannot know, and
        // a deliberate override of a derived exclude, to pin that the request wins.
        return ['type' => ['required', 'in:individual,company'], 'full_name' => ['required']];
    }

    /** @return array<string, string> */
    protected function ownMessages(): array
    {
        return ['company_name.required' => 'Name the company.'];
    }
}

it('composes the schema rules under the request own rules, which replace by key', function (): void {
    Route::post('/composed', fn (ComposedAccountRequest $request): array => $request->validated());

    $response = $this->postJson('/composed', ['type' => 'company', 'company_name' => '']);

    // company_name failed with the request's message; full_name failed because
    // the request REPLACED the derived exclude with required (the author's call).
    $response->assertStatus(422)
        ->assertJsonValidationErrors(['company_name' => 'Name the company.', 'full_name']);

    $this->postJson('/composed', ['type' => 'individual', 'full_name' => 'Ada', 'lines' => [['kind' => 'fixed', 'hours' => 'x']]])
        ->assertOk()
        ->assertJson(['type' => 'individual', 'full_name' => 'Ada', 'lines' => [['kind' => 'fixed']]]);
});

it('runs the composed rules on a precognitive request too, filtered to the asked-for key', function (): void {
    Route::post('/composed-live', fn (ComposedAccountRequest $request): string => 'never')
        ->middleware(HandlePrecognitiveRequests::class);

    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'company_name'];

    $this->withHeaders($headers)->postJson('/composed-live', ['type' => 'company', 'company_name' => '', 'full_name' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['company_name'])
        ->assertJsonMissingValidationErrors(['full_name', 'type']);

    // The exclusion holds on the live path: the hidden branch's derived required
    // cannot fire even when asked about directly.
    $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'lines.0.hours'])
        ->postJson('/composed-live', ['type' => 'company', 'company_name' => 'Ada Ltd', 'lines' => [['kind' => 'fixed', 'hours' => '']]])
        ->assertNoContent();

    $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'lines.0.hours'])
        ->postJson('/composed-live', ['type' => 'company', 'company_name' => 'Ada Ltd', 'lines' => [['kind' => 'hours', 'hours' => '']]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines.0.hours']);
});

it('refuses a precognitive request that reached it without the middleware, and passes the same request with it', function (): void {
    Route::post('/composed-bare', fn (ComposedAccountRequest $request): string => 'controller ran');
    Route::post('/composed-guarded', fn (ComposedAccountRequest $request): string => 'never')
        ->middleware(HandlePrecognitiveRequests::class);

    $headers = ['Precognition' => 'true', 'Precognition-Validate-Only' => 'company_name'];
    $body = ['type' => 'company', 'company_name' => 'Ada Ltd'];

    $refused = $this->withHeaders($headers)->postJson('/composed-bare', $body);

    expect($refused->exception)->toBeInstanceOf(LogicException::class)
        ->and($refused->exception?->getMessage())->toBe('ComposedAccountRequest received a Precognition request on a route without HandlePrecognitiveRequests, so the controller would run it as an ordinary submission. Add the middleware to the route the form submits to.');
    $refused->assertServerError()->assertDontSee('controller ran');

    $this->withHeaders($headers)->postJson('/composed-guarded', $body)->assertNoContent();
    $this->flushHeaders()->postJson('/composed-bare', [...$body, 'full_name' => 'Ada'])->assertOk()->assertSee('controller ran');
});

it('passes a precognitive request Oriel answers itself, which marks it as the middleware would', function (): void {
    Route::post('/composed-answered', fn (Request $request) => Precognition::answer($request, static fn (): mixed => app(ComposedAccountRequest::class)));

    $this->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'company_name'])
        ->postJson('/composed-answered', ['type' => 'company', 'company_name' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['company_name']);
});

final class ComposedYearRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make('/x')->schema([TextInput::make('2024')->required()]);
    }
}

final class BypassingRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return accountForm();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['only' => ['required']];
    }
}

it('keeps a numeric field name through composition', function (): void {
    Route::post('/composed-year', fn (ComposedYearRequest $request): array => $request->validated());

    $this->postJson('/composed-year', [])->assertStatus(422)->assertJsonValidationErrors(['2024']);
});

it('refuses a composing request that declares its own rules()', function (): void {
    Route::post('/composed-bypass', fn (BypassingRequest $request): array => $request->validated());

    $this->withoutExceptionHandling();

    expect(fn () => $this->postJson('/composed-bypass', ['only' => 'x']))->toThrow(LogicException::class);
});

// ---- numeric state: a posted numeric string reaches validated() as a number ----

function numericStateForm(): Form
{
    return Form::make('/x')->schema([
        Slider::make('score'),
        Slider::make('budget')->range(0, 1000)->default([10, 90]),
        TextInput::make('spinner')->inputType('number'),
        TextInput::make('reference')->rules(['numeric']),
        Currency::make('price'),
        Repeater::make('lines')->schema([Slider::make('share'), TextInput::make('note')]),
        Builder::make('content')->blocks([
            Block::make('rating')->schema([Slider::make('value')->label('Value')]),
            Block::make('code')->schema([TextInput::make('value')->label('Value')]),
        ]),
    ]);
}

final class NumericStateRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return numericStateForm();
    }

    /** @return array<string, mixed> */
    protected function ownRules(): array
    {
        return ['price' => ['nullable', 'numeric', 'decimal:0,2']];
    }
}

it('casts a numeric string posted to a numeric field to the number it spells', function (): void {
    Route::post('/numeric-state', fn (NumericStateRequest $request): array => [
        'validated' => array_map(get_debug_type(...), Arr::dot($request->validated())),
        'safe' => array_map(get_debug_type(...), Arr::dot($request->safe()->all())),
        'key' => get_debug_type($request->validated('score')),
    ]);

    $response = $this->postJson('/numeric-state', [
        'score' => '1e2',
        'budget' => ['1e1', '5e1'],
        'spinner' => '7',
        'reference' => '1e2',
        'price' => '1234.50',
        'lines' => [['share' => '2.5', 'note' => '12']],
        'content' => [['type' => 'rating', 'data' => ['value' => '3']], ['type' => 'code', 'data' => ['value' => '3']]],
    ])->assertOk();

    expect($response->json('validated'))->toMatchArray([
        'score' => 'float',
        'budget.0' => 'float',
        'budget.1' => 'float',
        'spinner' => 'float',
        'lines.0.share' => 'float',
        'content.0.data.value' => 'float',
        // Not numeric fields: a numeric rule alone casts nothing, the Currency
        // amount stays the decimal string it is designed to be, and a text field
        // in a row or in another block keeps its string.
        'reference' => 'string',
        'price' => 'string',
        'lines.0.note' => 'string',
        'content.1.data.value' => 'string',
    ])
        ->and($response->json('safe'))->toBe($response->json('validated'))
        ->and($response->json('key'))->toBe('float');
});

it('casts a posted number as v5 casts its state, and nothing that is not a number', function (): void {
    Route::post('/numeric-state-shapes', fn (NumericStateRequest $request): array => $request->validated());
    Route::post('/numeric-state-types', fn (NumericStateRequest $request): array => array_map(get_debug_type(...), Arr::dot($request->validated())));

    // v5's slider and number casts are floatval(): a whole number the renderer posts is a float too.
    $this->postJson('/numeric-state-types', ['score' => 40, 'budget' => [10, 20.5], 'spinner' => null, 'lines' => [['share' => 1]]])
        ->assertOk()
        ->assertExactJson(['score' => 'float', 'budget.0' => 'float', 'budget.1' => 'float', 'spinner' => 'null', 'lines.0.share' => 'float']);

    $this->postJson('/numeric-state-shapes', ['score' => 'abc', 'budget' => [10, 20]])->assertStatus(422)->assertJsonValidationErrors(['score']);

    // A number input declares no rule of its own, so a string that is not a number
    // reaches the walk and must pass through it untouched.
    $this->postJson('/numeric-state-shapes', ['score' => 40, 'budget' => [10, 20], 'spinner' => 'abc'])
        ->assertOk()
        ->assertJsonPath('spinner', 'abc');
});

it('derives numeric() and integer() as v5 does: the number type, its keyboard, its step and its rule', function (): void {
    expect(TextInput::make('a')->numeric()->getValidationRules())->toBe(['nullable', 'numeric'])
        ->and(TextInput::make('a')->integer()->getValidationRules())->toBe(['nullable', 'numeric', 'integer'])
        ->and(TextInput::make('a')->numeric()->toNode()['props'])->toMatchArray(['inputType' => 'number', 'inputMode' => 'decimal', 'step' => 'any'])
        ->and(TextInput::make('a')->integer()->toNode()['props'])->toMatchArray(['inputType' => 'number', 'inputMode' => 'numeric', 'step' => 1])
        ->and(TextInput::make('a')->numeric(false)->toNode()['props'])->not->toHaveKeys(['inputType', 'inputMode', 'step'])
        ->and(TextInput::make('a')->numeric(false)->getValidationRules())->toBe(['nullable']);
});

final class NumericInputRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return Form::make('/x')->schema([
            TextInput::make('count')->numeric(),
            TextInput::make('seats')->integer(),
            TextInput::make('later')->numeric(fn (Get $get): bool => $get('seats') !== null),
        ]);
    }
}

it('casts a numeric() or integer() input, as v5\'s number state cast does', function (): void {
    Route::post('/numeric-input', fn (NumericInputRequest $request): array => array_map(get_debug_type(...), $request->validated()));

    $this->postJson('/numeric-input', ['count' => '1e2', 'seats' => '42', 'later' => '3'])
        ->assertOk()
        ->assertExactJson(['count' => 'float', 'seats' => 'int', 'later' => 'float']);

    $this->postJson('/numeric-input', ['seats' => '4.5'])->assertStatus(422)->assertJsonValidationErrors(['seats']);
});
