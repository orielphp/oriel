<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rules\In;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Radio;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TagsInput;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Utilities\Get;

// ADR-0073: validation composition. The schema is a rules SOURCE the application's
// FormRequest composes; the FormRequest stays the authority (ADR-0005) and wins
// per key. A hidden field derives `exclude`, evaluated server side from the posted
// values, which is what keeps the "a form may never hide a validation failure"
// contract once required() is a rule.

function composedRequest(array $body): Request
{
    return Request::create('/account', 'POST', $body);
}

/** The ADR-0048 demo's shape: a branch per account type, a per-row condition. */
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
        ->and($multiple->getValidationRules())->toBe(['nullable'])
        ->and($multiple->getNestedRecursiveValidationRules())->toHaveCount(1)
        ->and($list->getNestedRecursiveValidationRules()[0])->toBeInstanceOf(In::class)
        ->and($radio[1])->toBeInstanceOf(In::class)
        ->and(Select::make('a')->optionsUrl('/opts')->getValidationRules())->toBe(['nullable'])
        // A static list beside an async source is a PARTIAL list (ADR-0031 E2), so
        // it whitelists nothing; the FormRequest's exists/in carries that case.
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
        ->and($company['lines.*'])->toBeInstanceOf(NestedRules::class);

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
