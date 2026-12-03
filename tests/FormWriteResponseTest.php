<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Form;

/*
 * The one answer to a form saved without navigating (ADR-0033 amendment of 2026-12-02, the form's
 * counterpart of the cell edit and the reorder): what the reader's request receives for a success,
 * a validation failure, a refusal and a crash, read from the response of a real route.
 */

class SaveSettingRow extends Model
{
    protected $table = 'save_setting_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SaveSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['name' => ['sometimes', 'max:8'], 'notify' => ['sometimes', 'boolean']];
    }
}

beforeEach(function (): void {
    Schema::create('save_setting_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('name')->default('alpha');
        $table->boolean('notify')->default(false);
    });

    SaveSettingRow::insert(['id' => 1]);

    $form = fn (bool $allowed = true): Form => Form::make('/settings')
        ->saveUsing('/settings/save', 'patch')
        ->authorizeSaveUsing(fn (): bool => $allowed)
        ->schema([Toggle::make('notify')->savesOnChange(), TextInput::make('name')]);

    Route::patch('/fs/save', fn (SaveSettingRequest $request) => $form()->respondToSave($request, SaveSettingRow::find(1)));
    Route::patch('/fs/plain', fn (Request $request) => $form()->respondToSave($request, SaveSettingRow::find(1)));
    Route::patch('/fs/with', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        with: [Notification::make('n1')->title('Saved')->success(), Effect::refresh('rows')],
    ));
    Route::patch('/fs/state', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: function (SaveSettingRow $record, array $state): array {
            $record->forceFill($state)->save();

            return ['name' => strtoupper($record->name)];
        },
    ));
    Route::patch('/fs/returns/{value}', fn (Request $request, string $value) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: fn () => match ($value) {
            'true' => true,
            'string' => 'saved',
            'empty' => [],
            default => ['name' => 'ZULU'],
        },
    ));
    Route::patch('/fs/denied', fn (Request $request) => $form(false)->respondToSave($request, SaveSettingRow::find(1)));
    Route::patch('/fs/refused', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: fn () => throw new AuthorizationException('Not yours.'),
    ));
    Route::patch('/fs/hidden/{id}', fn (Request $request, string $id) => $form()->respondToSave(
        $request,
        SaveSettingRow::findOrFail($id),
        write: fn () => Response::denyAsNotFound('Hidden.')->authorize(),
    ));
    Route::patch('/fs/plain/{id}', fn (Request $request, string $id) => $form()->respondToSave($request, SaveSettingRow::findOrFail($id)));
    Route::patch('/fs/locked', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: fn () => Response::denyWithStatus(409, 'Locked.')->authorize(),
    ));
    Route::patch('/fs/rejected', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: fn () => throw ValidationException::withMessages(['name' => 'Taken.']),
    ));
    Route::patch('/fs/crash', fn (Request $request) => $form()->respondToSave(
        $request,
        SaveSettingRow::find(1),
        write: fn () => throw new RuntimeException('SQLSTATE[HY000] secret'),
    ));
});

afterEach(function (): void {
    Schema::dropIfExists('save_setting_rows');
});

it('answers an accepted save with 200 and an empty object, and writes the validated fields', function (): void {
    $this->patchJson('/fs/save', ['name' => 'zulu', 'notify' => true])->assertOk()->assertExactJson([]);

    expect(SaveSettingRow::find(1)->only(['name', 'notify']))->toBe(['name' => 'zulu', 'notify' => 1]);
});

it('reads the write closure\'s return as the answer\'s state only when it is a non empty array, as respondToEdit() reads no return at all', function (string $value, array $answer): void {
    $this->patchJson('/fs/returns/'.$value, ['name' => 'zulu'])->assertOk()->assertExactJson($answer);
})->with([
    'true' => ['true', []],
    'a string' => ['string', []],
    'an empty array' => ['empty', []],
    'an array' => ['array', ['state' => ['name' => 'ZULU']]],
]);

it('carries the toast and the effects the handler asked for', function (): void {
    $answer = $this->patchJson('/fs/with', ['name' => 'zulu'])->assertOk();

    expect($answer->json('oriel.notifications.0.title'))->toBe('Saved')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('success')
        ->and($answer->json('oriel.effects.0.type'))->toBe('refresh')
        ->and($answer->json('state'))->toBeNull();
});

it('answers with the state the write closure returns, for the response to write back', function (): void {
    $this->patchJson('/fs/state', ['name' => 'zulu'])->assertOk()->assertExactJson(['state' => ['name' => 'ZULU']]);

    expect(SaveSettingRow::find(1)->name)->toBe('zulu');
});

it('answers a body the form request rejects with its 422, before anything is written', function (): void {
    $this->patchJson('/fs/save', ['name' => 'far too long a name'])->assertStatus(422)->assertJsonPath('errors.name.0', fn (string $message): bool => $message !== '');

    expect(SaveSettingRow::find(1)->name)->toBe('alpha');
});

it('answers a ValidationException from the write with 422, the error under the field and a danger toast', function (): void {
    $answer = $this->patchJson('/fs/rejected', ['name' => 'zulu'])->assertStatus(422);

    expect($answer->json('errors.name.0'))->toBe('Taken.')
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Could not save')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('danger')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Taken.');
});

it('answers a save the form refuses with 403 and a toast, and writes nothing', function (): void {
    $answer = $this->patchJson('/fs/denied', ['name' => 'zulu'])->assertForbidden();

    expect($answer->json('message'))->toBe(__('oriel::forms.save_not_allowed'))
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Not saved')
        ->and($answer->json('oriel.notifications.0.body'))->toBe(__('oriel::forms.save_not_allowed'))
        ->and(SaveSettingRow::find(1)->name)->toBe('alpha');
});

it('answers a key naming no field with the same 403', function (): void {
    $this->patchJson('/fs/plain', ['is_admin' => true])->assertForbidden()->assertJsonPath('oriel.notifications.0.status', 'danger');

    expect(SaveSettingRow::find(1)->name)->toBe('alpha');
});

it('answers an AuthorizationException from the write with 403 and the exception message', function (): void {
    $answer = $this->patchJson('/fs/refused', ['name' => 'zulu'])->assertForbidden();

    expect($answer->json('message'))->toBe('Not yours.')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Not yours.');
});

it('answers a save a policy refuses as not found exactly as a record that is not there, with no toast', function (): void {
    $refused = $this->patchJson('/fs/hidden/1', ['name' => 'zulu'])->assertNotFound();

    SaveSettingRow::destroy(1);
    $missing = $this->patchJson('/fs/plain/1', ['name' => 'zulu'])->assertNotFound();

    expect($refused->json())->toBe($missing->json())->and($refused->json())->not->toHaveKey('oriel');
});

it('answers a save a policy refuses with its own status and the toast', function (): void {
    $answer = $this->patchJson('/fs/locked', ['name' => 'zulu'])->assertStatus(409);

    expect($answer->json('message'))->toBe('Locked.')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Locked.')
        ->and(SaveSettingRow::find(1)->name)->toBe('alpha');
});

it('does not disguise a crash as a validation failure or a refusal', function (): void {
    $this->patchJson('/fs/crash', ['name' => 'zulu'])->assertStatus(500);
});
