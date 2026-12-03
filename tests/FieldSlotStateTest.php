<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Http\Concerns\ComposesSchemaValidation;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

/*
 * A field placed in another field's slot (belowErrorMessage() and its siblings) is real form state,
 * as in v5, where Schema::getFlatComponents() visits every child schema and the form's validation,
 * state and saving read that list (ADR-0016 amendment of 2026-12-03, round 28). The slots that
 * post elsewhere stay out: a Select's option forms and a Repeater's item template.
 */

class FssRow extends Model
{
    protected $table = 'fss_rows';

    protected $guarded = [];

    public $timestamps = false;
}

function fssForm(): Form
{
    return Form::make('/fss')->saveUsing('/fss/save', 'patch')->saveWithoutAuthorization()->schema([
        TextInput::make('name')->belowErrorMessage([TextInput::make('nick')->required()->maxLength(5)]),
    ]);
}

class FssSaveRequest extends FormRequest
{
    use ComposesSchemaValidation;

    public function authorize(): bool
    {
        return true;
    }

    protected function schema(): Form
    {
        return fssForm();
    }
}

beforeEach(function (): void {
    Schema::create('fss_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->default('alpha');
        $table->string('nick')->default('ally');
    });

    FssRow::insert(['id' => 1]);

    Route::patch('/fss/save', fn (FssSaveRequest $request) => fssForm()->respondToSave($request, FssRow::find(1)));
});

afterEach(function (): void {
    Schema::dropIfExists('fss_rows');
});

it('answers 422 under the slot field\'s own name for a bad value, and writes nothing', function (): void {
    $this->patchJson('/fss/save', ['name' => 'zulu', 'nick' => 'far too long'])->assertStatus(422)->assertJsonValidationErrors(['nick']);

    expect(FssRow::find(1)->only(['name', 'nick']))->toBe(['name' => 'alpha', 'nick' => 'ally']);
});

it('saves a good value of the slot field', function (): void {
    $this->patchJson('/fss/save', ['name' => 'zulu', 'nick' => 'zed'])->assertOk();

    expect(FssRow::find(1)->only(['name', 'nick']))->toBe(['name' => 'zulu', 'nick' => 'zed']);
});

it('excludes the slot field of a hidden owner, as a field under a hidden container is', function (): void {
    $form = Form::make('/fss')->schema([TextInput::make('name')->hidden()->belowErrorMessage([TextInput::make('nick')->required()])]);

    expect($form->getValidationRules(request()))->toBe(['name' => ['exclude'], 'nick' => ['exclude']]);
});

it('drops a posted value of the slot field of a hidden owner from an unvalidated save', function (): void {
    Route::patch('/fss/plain', fn (Request $request) => Form::make('/fss')->saveUsing('/fss/plain', 'patch')->saveWithoutAuthorization()
        ->schema([TextInput::make('name')->belowErrorMessage([TextInput::make('nick')]), TextInput::make('other')->hidden()->belowErrorMessage([TextInput::make('shy')])])
        ->respondToSave($request, FssRow::find(1), write: fn (FssRow $record, array $state): array => ['state' => $state]));

    $this->patchJson('/fss/plain', ['name' => 'zulu', 'nick' => 'zed', 'shy' => 'x'])->assertOk()->assertExactJson(['state' => ['state' => ['name' => 'zulu', 'nick' => 'zed']]]);
});

it('fills the slot field from the record', function (): void {
    $form = Form::make('/fss')->schema([TextInput::make('name')->belowErrorMessage([TextInput::make('nick')])])->fill(['name' => 'Alpha', 'nick' => 'Ally']);
    $owner = $form->toNode()['children'][0];

    expect($owner['props']['default'])->toBe('Alpha')
        ->and($owner['slots']['below-error-message'][0]['props']['default'])->toBe('Ally');
});

it('lists the slot field among the declared and savable names, and an option form\'s field in neither', function (): void {
    $form = Form::make('/fss')->schema([
        TextInput::make('name')->belowErrorMessage([TextInput::make('nick')]),
        Select::make('owner')->options(['a' => 'A'])->createOptionForm([TextInput::make('optionName')]),
    ]);

    expect($form->declaredFieldNames())->toBe(['name', 'nick', 'owner'])
        ->and($form->savableFieldNames())->toBe(['name', 'nick', 'owner']);
});

it('leaves the slot field of a modal\'s field to the modal, not to the form that holds the action', function (): void {
    $modal = [TextInput::make('inModal')->belowErrorMessage([TextInput::make('deep')->required()])];
    $form = Form::make('/fss')->schema([
        TextInput::make('title'),
        Section::make('S')->headerActions([Action::make('Edit')->key('edit')->action('/fss/edit')->schema($modal)])->schema([TextInput::make('team')]),
    ]);
    $action = $form->subtreeComponents()[array_search(true, array_map(static fn ($component): bool => $component instanceof Action, $form->subtreeComponents()), true)];

    expect(array_keys($form->getValidationRules(request())))->toBe(['title', 'team'])
        ->and($form->declaredFieldNames())->toBe(['title', 'team'])
        ->and(array_keys($action->modalSchemaForm()->getValidationRules(request())))->toBe(['inModal', 'deep'])
        ->and($action->drawnStateKeys())->toBe(['inModal', 'deep']);
});

it('leaves a repeater\'s item template out of the form\'s state once the form is drawn', function (): void {
    $form = Form::make('/fss')->schema([Repeater::make('items')->schema([TextInput::make('label')->required()])]);
    $form->toNode();

    expect($form->declaredFieldNames())->toBe(['items'])
        ->and(array_keys($form->getValidationRules(request())))->toBe(['items', 'items.*']);
});
