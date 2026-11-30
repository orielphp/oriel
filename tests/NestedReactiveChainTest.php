<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/*
 * The reactive round trip of a modal form in a table two row modals down names every outer row,
 * outermost first, as the call route's `outer` does (ADR-0170 amendment of 2026-11-30): each row
 * is found through its own table's query with its opener visible and enabled for it.
 */

class NrcThing extends Model
{
    protected $table = 'nrc_things';

    protected $guarded = [];

    public $timestamps = false;
}

function nrcTable(string $id, int $level, array $actions): Table
{
    return Table::make($id)->query(NrcThing::query()->where('level', $level))->columns([TextColumn::make('name')])->recordActions($actions);
}

class NrcPage extends Page
{
    protected function content(): array
    {
        return [nrcTable('outer', 0, [
            Action::make('Open')->key('open')->hidden(fn (NrcThing $record): bool => $record->getAttribute('name') === 'hidden')->modalContent([
                nrcTable('one', 1, [
                    Action::make('Deeper')->key('deeper')->modalContent([
                        nrcTable('two', 2, [
                            Action::make('Rename')->key('rename')->action(static fn (): null => null)->schema([
                                TextInput::make('name')->live(),
                                TextInput::make('echo')->visible(fn ($get, NrcThing $record): bool => $get('name') === $record->getAttribute('name')),
                            ]),
                        ]),
                    ]),
                ]),
            ]),
        ])];
    }
}

beforeEach(function (): void {
    Schema::create('nrc_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->unsignedTinyInteger('level');
    });

    NrcThing::insert([
        ['id' => 1, 'name' => 'a', 'level' => 0],
        ['id' => 2, 'name' => 'hidden', 'level' => 0],
        ['id' => 3, 'name' => 'a1', 'level' => 1],
        ['id' => 5, 'name' => 'a1x', 'level' => 2],
    ]);

    Page::route('nrc', NrcPage::class);
});

afterEach(fn () => Schema::dropIfExists('nrc_things'));

/** @param  list<mixed>|null  $chain */
function nrcScope(mixed $test, ?array $chain): ?array
{
    return $test->post('/nrc/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['name' => 'a1x'],
        'updated' => 'name',
        'action' => 'rename',
        Page::REACTIVE_RECORD_KEY => '5',
        ...($chain === null ? [] : [Page::REACTIVE_OUTER_RECORDS_KEY => $chain]),
    ]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

it('answers a modal form two row modals down for the chain of outer rows', function (): void {
    $answer = nrcScope($this, ['1', '3']);

    expect(array_column(array_column($answer['children'] ?? [], 'props'), 'name'))->toBe(['name', 'echo']);
});

it('answers nothing for a chain its tables do not reach or its openers hide', function (?array $chain): void {
    expect(nrcScope($this, $chain))->toBeNull();
})->with([
    'no chain' => [null],
    'too short' => [['3']],
    'swapped' => [['3', '1']],
    'opener hidden for the outer row' => [['2', '3']],
    'not strings' => [[1, 3]],
]);
