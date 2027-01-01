<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Columns\SelectColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\TextInputColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The one answer to a non navigating cell edit and a reorder (ADR-0033 amendment of 2026-12-02):
 * what the reader's request receives for a success, a validation failure, a refusal and a crash,
 * read from the response of a real route, never from the session or an internal call.
 */

class WriteRow extends Model
{
    protected $table = 'write_rows';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function (): void {
    Schema::create('write_rows', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->string('status')->default('todo');
        $table->integer('position')->nullable();
    });

    WriteRow::insert([
        ['id' => 1, 'title' => 'alpha', 'status' => 'todo', 'position' => 10],
        ['id' => 2, 'title' => 'bravo', 'status' => 'todo', 'position' => 20],
        ['id' => 3, 'title' => 'charlie', 'status' => 'todo', 'position' => 30],
    ]);

    // The table is rebuilt per request, as an application's route does.
    $table = fn (): Table => Table::make('rows')
        ->query(WriteRow::query())
        ->columns([
            TextInputColumn::make('title')->updateStateUsing('/rows/{key}')->rules(['required', 'max:8']),
            SelectColumn::make('status')->updateStateUsing('/rows/{key}')->options(['todo' => 'To do', 'done' => 'Done']),
            TextColumn::make('position'),
        ])
        ->reorderable('position')
        ->reorderUsing('/rows/reorder', 'patch');

    Route::post('/wr/edit/{id}', fn (Request $request, string $id) => $table()->respondToEdit($request, WriteRow::findOrFail($id)));
    Route::post('/wr/edit-with/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        with: [Notification::make('n1')->title('Saved')->success(), Effect::refresh('rows')],
    ));
    Route::post('/wr/edit-refused/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: fn () => throw new AuthorizationException('Not yours.'),
    ));
    Route::post('/wr/edit-returning/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: function (WriteRow $record, mixed $state): array {
            $record->forceFill(['title' => $state])->save();

            return ['cell' => 'ignored'];
        },
    ));
    Route::post('/wr/edit-hidden/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: fn () => Response::denyAsNotFound('Hidden.')->authorize(),
    ));
    Route::post('/wr/edit-locked/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: fn () => Response::denyWithStatus(409, 'Locked.')->authorize(),
    ));
    Route::post('/wr/reorder-hidden', fn (Request $request) => $table()->respondToReorder($request, write: fn () => Response::denyAsNotFound('Hidden.')->authorize()));
    Route::post('/wr/reorder-locked', fn (Request $request) => $table()->respondToReorder($request, write: fn () => Response::denyWithStatus(409, 'Locked.')->authorize()));
    Route::post('/wr/reorder-missing', fn () => abort(404));
    Route::post('/wr/edit-crash/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: fn () => throw new RuntimeException('SQLSTATE[HY000] secret'),
    ));
    Route::post('/wr/edit-custom/{id}', fn (Request $request, string $id) => $table()->respondToEdit(
        $request,
        WriteRow::findOrFail($id),
        write: fn (WriteRow $record, mixed $state) => $record->forceFill(['title' => strtoupper((string) $state)])->save(),
    ));
    Route::post('/wr/reorder', fn (Request $request) => $table()->respondToReorder($request));
    Route::post('/wr/reorder-with', fn (Request $request) => $table()->respondToReorder($request, with: [Effect::refresh('rows')]));
    Route::post('/wr/reorder-refused', fn (Request $request) => $table()->respondToReorder($request, write: fn () => throw new AuthorizationException('Not yours.')));
    Route::post('/wr/reorder-crash', fn (Request $request) => $table()->respondToReorder($request, write: fn () => throw new RuntimeException('SQLSTATE[HY000] secret')));
});

afterEach(function (): void {
    Schema::dropIfExists('write_rows');
});

it('answers an accepted edit with 200 and the settled cell, and writes the row', function (): void {
    $this->postJson('/wr/edit/1', ['column' => 'title', 'value' => 'zulu'])
        ->assertOk()
        ->assertExactJson(['cell' => ['value' => 'zulu']]);

    expect(WriteRow::find(1)->title)->toBe('zulu');
});

it('carries the toast and the effects the handler asked for beside the cell', function (): void {
    $answer = $this->postJson('/wr/edit-with/1', ['column' => 'title', 'value' => 'zulu'])->assertOk();

    expect($answer->json('cell'))->toBe(['value' => 'zulu'])
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Saved')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('success')
        ->and($answer->json('oriel.effects.0.type'))->toBe('refresh');
});

it('hands the write to the closure when one is given', function (): void {
    $this->postJson('/wr/edit-custom/1', ['column' => 'title', 'value' => 'zulu'])
        ->assertOk()
        ->assertExactJson(['cell' => ['value' => 'ZULU']]);

    expect(WriteRow::find(1)->title)->toBe('ZULU');
});

it('answers a rejected edit with 422, the error under the column and a danger toast, and writes nothing', function (): void {
    $answer = $this->postJson('/wr/edit/1', ['column' => 'title', 'value' => 'far too long a title'])->assertStatus(422);

    expect($answer->json('errors.title.0'))->toBeString()
        ->and($answer->json('message'))->toBeString()
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Could not save')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('danger')
        ->and($answer->json('oriel.notifications.0.body'))->toBe($answer->json('errors.title.0'))
        ->and(WriteRow::find(1)->title)->toBe('alpha');
});

it('answers a column the table does not make editable with the same 422', function (): void {
    $this->postJson('/wr/edit/1', ['column' => 'position', 'value' => 5])
        ->assertStatus(422)
        ->assertJsonPath('errors.column.0', __('oriel::tables.edit_column_not_editable', ['column' => 'position']));

    expect(WriteRow::find(1)->position)->toBe(10);
});

it('answers a select value outside the options with the 422 and the same toast, as the other cells do', function (): void {
    $this->postJson('/wr/edit/1', ['column' => 'status', 'value' => 'nope'])
        ->assertStatus(422)
        ->assertJsonPath('oriel.notifications.0.title', 'Could not save');
});

it('answers a refused edit with 403 and a toast, and writes nothing', function (): void {
    $answer = $this->postJson('/wr/edit-refused/1', ['column' => 'title', 'value' => 'zulu'])->assertForbidden();

    expect($answer->json('message'))->toBe('Not yours.')
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Not saved')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Not yours.')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('danger')
        ->and(WriteRow::find(1)->title)->toBe('alpha');
});

it('reads nothing from the write closure\'s return, the cell always being the record\'s own after the write', function (): void {
    $answer = $this->postJson('/wr/edit-returning/1', ['column' => 'title', 'value' => 'zulu'])->assertOk();

    expect($answer->json('cell'))->not->toBe('ignored')->and(WriteRow::find(1)->title)->toBe('zulu');
});

it('answers an edit a policy refuses as not found exactly as a record that is not there, with no toast', function (): void {
    $refused = $this->postJson('/wr/edit-hidden/1', ['column' => 'title', 'value' => 'zulu'])->assertNotFound();

    WriteRow::destroy(1);
    $missing = $this->postJson('/wr/edit/1', ['column' => 'title', 'value' => 'zulu'])->assertNotFound();

    expect($refused->json())->toBe($missing->json())->and($refused->json())->not->toHaveKey('oriel');
});

it('answers an edit a policy refuses with its own status and the toast', function (): void {
    $answer = $this->postJson('/wr/edit-locked/1', ['column' => 'title', 'value' => 'zulu'])->assertStatus(409);

    expect($answer->json('message'))->toBe('Locked.')
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Not saved')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Locked.')
        ->and(WriteRow::find(1)->title)->toBe('alpha');
});

it('does not disguise a crash as a validation failure or a refusal', function (): void {
    $this->postJson('/wr/edit-crash/1', ['column' => 'title', 'value' => 'zulu'])->assertStatus(500);
});

it('answers an accepted reorder with 200 and an empty body, and writes the order', function (): void {
    $this->postJson('/wr/reorder', ['keys' => ['3', '1', '2']])->assertOk()->assertExactJson([]);

    expect(WriteRow::query()->orderBy('position')->pluck('id')->all())->toBe([3, 1, 2]);
});

it('carries the effects the reorder handler asked for', function (): void {
    $answer = $this->postJson('/wr/reorder-with', ['keys' => ['2', '1', '3']])->assertOk();

    expect($answer->json('oriel.effects.0.type'))->toBe('refresh')
        ->and($answer->json('oriel.notifications'))->toBeNull();
});

it('answers a refused reorder claim with 422, the error under keys and a danger toast, and writes nothing', function (): void {
    $answer = $this->postJson('/wr/reorder', ['keys' => ['1', '1']])->assertStatus(422);

    expect($answer->json('errors.keys.0'))->toBe(__('oriel::tables.reorder_duplicate'))
        ->and($answer->json('oriel.notifications.0.title'))->toBe('Could not save the new order')
        ->and($answer->json('oriel.notifications.0.status'))->toBe('danger')
        ->and($answer->json('oriel.notifications.0.body'))->toBe(__('oriel::tables.reorder_duplicate'))
        ->and(WriteRow::query()->orderBy('id')->pluck('position')->all())->toBe([10, 20, 30]);
});

it('answers a refused reorder with 403 and a toast, and writes nothing', function (): void {
    $answer = $this->postJson('/wr/reorder-refused', ['keys' => ['3', '1', '2']])->assertForbidden();

    expect($answer->json('oriel.notifications.0.title'))->toBe('Not saved')
        ->and($answer->json('oriel.notifications.0.body'))->toBe('Not yours.')
        ->and(WriteRow::query()->orderBy('id')->pluck('position')->all())->toBe([10, 20, 30]);
});

it('answers a reorder a policy refuses as not found exactly as a route that is not there, with no toast', function (): void {
    $refused = $this->postJson('/wr/reorder-hidden', ['keys' => ['3', '1', '2']])->assertNotFound();
    $missing = $this->postJson('/wr/reorder-missing', ['keys' => ['3', '1', '2']])->assertNotFound();

    expect($refused->json())->toBe($missing->json())->and($refused->json())->not->toHaveKey('oriel')
        ->and(WriteRow::query()->orderBy('id')->pluck('position')->all())->toBe([10, 20, 30]);
});

it('answers a reorder a policy refuses with its own status and the toast', function (): void {
    $answer = $this->postJson('/wr/reorder-locked', ['keys' => ['3', '1', '2']])->assertStatus(409);

    expect($answer->json('oriel.notifications.0.body'))->toBe('Locked.')
        ->and(WriteRow::query()->orderBy('id')->pluck('position')->all())->toBe([10, 20, 30]);
});

it('does not disguise a reorder crash as a validation failure or a refusal', function (): void {
    $this->postJson('/wr/reorder-crash', ['keys' => ['3', '1', '2']])->assertStatus(500);
});

it('refuses a malformed edit with a 422 and writes nothing', function (array $body, string $field): void {
    Route::post('/wr/edit-boolean/{id}', fn (Request $request, string $id) => Table::make('rows')
        ->query(WriteRow::query())
        ->columns([
            TextInputColumn::make('title')->updateStateUsing('/rows/{key}'),
            SelectColumn::make('status')->updateStateUsing('/rows/{key}')->options(['todo' => 'To do', 'done' => 'Done']),
            ToggleColumn::make('position')->updateStateUsing('/rows/{key}'),
        ])
        ->respondToEdit($request, WriteRow::findOrFail($id)));

    $before = WriteRow::findOrFail(1)->getAttributes();

    $this->postJson('/wr/edit-boolean/1', $body)->assertStatus(422)->assertJsonValidationErrorFor($field);

    expect(WriteRow::findOrFail(1)->getAttributes())->toBe($before);

    // The positive control: a false is a value.
    $this->postJson('/wr/edit-boolean/1', ['column' => 'position', 'value' => false])->assertOk()->assertJsonPath('cell.value', false);
    expect(WriteRow::findOrFail(1)->position)->toBe(0);
})->with([
    'a null boolean' => [['column' => 'position', 'value' => null], 'position'],
    'an empty boolean' => [['column' => 'position', 'value' => ''], 'position'],
    'a list for a boolean' => [['column' => 'position', 'value' => [true]], 'position'],
    'a missing value' => [['column' => 'position'], 'value'],
    'a missing text value' => [['column' => 'title'], 'value'],
    'a list for a text input' => [['column' => 'title', 'value' => ['x']], 'title'],
    'a list for a select' => [['column' => 'status', 'value' => ['done']], 'status'],
    'a list of columns' => [['column' => ['position'], 'value' => true], 'column'],
    'no column' => [['value' => true], 'column'],
]);

it('still clears a text cell whose null is the value', function (): void {
    Schema::table('write_rows', fn (Blueprint $table) => $table->string('note')->nullable()->default('kept'));
    Route::post('/wr/edit-note/{id}', fn (Request $request, string $id) => Table::make('rows')
        ->query(WriteRow::query())
        ->columns([TextInputColumn::make('note')->updateStateUsing('/rows/{key}')])
        ->respondToEdit($request, WriteRow::findOrFail($id)));

    $this->postJson('/wr/edit-note/1', ['column' => 'note', 'value' => null])->assertOk();

    expect(WriteRow::findOrFail(1)->getAttribute('note'))->toBeNull();
});
