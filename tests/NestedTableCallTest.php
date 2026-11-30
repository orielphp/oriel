<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * ADR-0170 amendment: a table drawn inside a row's modal routes every action it holds with the key
 * of every row on the path. Each row is found through its own table's query, with the rows further
 * out lent, and its opener asked visible, enabled and authorized for it; a call without the chain,
 * or with one naming a row its table does not reach, answers 404 and runs nothing.
 */

final class NtcLog
{
    /** @var list<string> */
    public static array $log = [];
}

class NtcThing extends Model
{
    use SoftDeletes;

    protected $table = 'ntc_things';

    protected $guarded = [];

    public $timestamps = false;
}

function ntcAction(string $key): Action
{
    return Action::make(ucfirst($key))->key($key)->action(static function (?NtcThing $record = null) use ($key): void {
        NtcLog::$log[] = $key.($record === null ? '' : ':'.$record->getAttribute('name'));
    });
}

/** The rows of one level: a key of another level is out of its query. */
function ntcInner(string $prefix, int $level, array $deeper = []): Table
{
    return Table::make($prefix)
        ->query(NtcThing::query()->where('level', $level))
        ->columns([TextColumn::make('name')])
        ->recordActions([ntcAction($prefix.'row'), ...$deeper])
        ->headerActions([ntcAction($prefix.'head')])
        ->toolbarActions([ntcAction($prefix.'tool'), BulkAction::make(ucfirst($prefix).'bulk')->key($prefix.'bulk')->action(static function (iterable $records) use ($prefix): void {
            foreach ($records as $record) {
                NtcLog::$log[] = $prefix.'bulk:'.$record->getAttribute('name');
            }
        })]);
}

class NtcNestedPage extends Page
{
    protected function content(): array
    {
        return [Table::make('outer')->query(NtcThing::query()->where('level', 0))->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')
                ->key('open')
                ->schema([TextInput::make('note')])
                ->action(static fn (): null => null)
                ->hidden(fn (NtcThing $record): bool => $record->getAttribute('name') === 'hidden')
                ->disabled(fn (NtcThing $record): bool => $record->getAttribute('name') === 'disabled')
                ->authorize(fn (NtcThing $record): bool => $record->getAttribute('name') !== 'refused')
                ->modalContent([
                    // Asked of the outer row it is lent, on the way to the inner table.
                    Section::make('Inner')->visible(static fn (?NtcThing $record): bool => $record?->getAttribute('name') !== 'sectionless')->schema([
                        ntcInner('one', 1, [Action::make('Deeper')->key('deeper')->modalContent([ntcInner('two', 2)])]),
                    ]),
                ]),
        ])];
    }
}

beforeEach(function (): void {
    NtcLog::$log = [];

    Schema::create('ntc_things', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->unsignedTinyInteger('level');
        $table->unsignedInteger('parent_id')->nullable();
        $table->softDeletes();
    });

    NtcThing::insert([
        ['id' => 1, 'name' => 'a', 'level' => 0],
        ['id' => 2, 'name' => 'hidden', 'level' => 0],
        ['id' => 3, 'name' => 'a1', 'level' => 1],
        ['id' => 4, 'name' => 'trashed1', 'level' => 1],
        ['id' => 5, 'name' => 'a1x', 'level' => 2],
        ['id' => 6, 'name' => 'trashed', 'level' => 0],
        ['id' => 8, 'name' => 'refused', 'level' => 0],
        ['id' => 11, 'name' => 'sectionless', 'level' => 0],
        ['id' => 10, 'name' => 'disabled', 'level' => 0],
    ]);
    NtcThing::query()->whereKey([4, 6])->delete();

    Page::route('ntc', NtcNestedPage::class);
    Page::route('ntco', NtcOwnedPage::class);
});

afterEach(fn () => Schema::dropIfExists('ntc_things'));

/** @param  list<string>|null  $chain */
function ntcCall(mixed $test, string $path, ?array $chain, array $data = []): int
{
    $query = $chain === null ? '' : (str_contains($path, '?') ? '&' : '?').'outer='.rawurlencode((string) json_encode($chain));

    return $test->post('/ntc/'.Page::CALL_SEGMENT.'/'.$path.$query, $data)->status();
}

it('answers 404 to every action of a table inside a row modal called without its outer rows, running nothing', function (string $path, array $data): void {
    expect(ntcCall($this, $path, null, $data))->toBe(404)
        ->and(NtcLog::$log)->toBe([]);
})->with([
    'inner row' => ['onerow/3', []],
    'inner header' => ['onehead', []],
    'inner toolbar' => ['onetool', []],
    'inner bulk' => ['onebulk?bulk=1', ['mode' => 'explicit', 'records' => ['3']]],
    'deeper opener' => ['deeper/3', []],
    'depth two row' => ['tworow/5', []],
    'depth two header' => ['twohead', []],
    'depth two bulk' => ['twobulk?bulk=1', ['mode' => 'explicit', 'records' => ['5']]],
    'inner row as a table action' => ['onerow/3?table=1', []],
]);

it('runs every action of a table inside a row modal for the outer rows its openers show', function (string $path, array $chain, array $data, string $ran): void {
    expect(ntcCall($this, $path, $chain, $data))->toBe(302)
        ->and(NtcLog::$log)->toBe([$ran]);
})->with([
    'inner row' => ['onerow/3', ['1'], [], 'onerow:a1'],
    'inner header' => ['onehead', ['1'], [], 'onehead'],
    'inner toolbar' => ['onetool', ['1'], [], 'onetool'],
    'inner bulk' => ['onebulk?bulk=1', ['1'], ['mode' => 'explicit', 'records' => ['3']], 'onebulk:a1'],
    'depth two row' => ['tworow/5', ['1', '3'], [], 'tworow:a1x'],
    'depth two header' => ['twohead', ['1', '3'], [], 'twohead'],
    'depth two bulk' => ['twobulk?bulk=1', ['1', '3'], ['mode' => 'explicit', 'records' => ['5']], 'twobulk:a1x'],
]);

it('answers 404 for an outer row its opener is hidden, refused or trashed for, a row out of its table\'s query and a chain of the wrong length', function (string $path, array $chain, array $data): void {
    expect(ntcCall($this, $path, $chain, $data))->toBe(404)
        ->and(NtcLog::$log)->toBe([]);
})->with([
    'opener hidden for the outer row, header' => ['onehead', ['2'], []],
    'opener hidden for the outer row, row' => ['onerow/3', ['2'], []],
    'opener hidden for the outer row, bulk' => ['onebulk?bulk=1', ['2'], ['mode' => 'explicit', 'records' => ['3']]],
    'opener refused for the outer row' => ['onehead', ['8'], []],
    'opener disabled for the outer row' => ['onehead', ['10'], []],
    'opener disabled for the outer row, toolbar' => ['onetool', ['10'], []],
    'depth two, chain swapped' => ['tworow/5', ['3', '1'], []],
    'section around the inner table hidden for the outer row' => ['onehead', ['11'], []],
    'trashed outer row' => ['onehead', ['6'], []],
    'trashed inner row' => ['onerow/4', ['1'], []],
    'outer key out of the outer query' => ['onehead', ['3'], []],
    'inner row out of the inner query' => ['onerow/5', ['1'], []],
    'unknown outer row' => ['onehead', ['99'], []],
    'depth two, short chain' => ['twohead', ['1'], []],
    'depth one, long chain' => ['onehead', ['1', '3'], []],
    'depth two, middle row out of its query' => ['tworow/5', ['1', '5'], []],
    'depth two, under a hidden opener' => ['tworow/5', ['2', '3'], []],
    'depth two, deepest row out of its query' => ['tworow/3', ['1', '3'], []],
    'not a list' => ['onehead', ['a' => '1'], []],
    'not strings' => ['onehead', [1], []],
]);

it('points every action of a table inside a row modal at the call route with its outer rows\' placeholder', function (): void {
    // The opener's modal reads its row, so it arrives on the row's own round trip.
    $answer = $this->post('/ntc/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'open', Page::REACTIVE_RECORD_KEY => '1']], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
    $json = (string) json_encode($answer, JSON_UNESCAPED_SLASHES);
    $call = '/ntc/'.Page::CALL_SEGMENT;
    $outer = Page::CALL_OUTER.'='.Page::OUTER_PLACEHOLDER;

    expect($json)->toContain('"'.$call.'/onehead?'.$outer.'"')
        ->and($json)->toContain('"'.$call.'/onerow/{key}?'.$outer.'"')
        ->and($json)->toContain('"'.$call.'/onebulk?bulk=1&'.$outer.'"')
        ->and($json)->toContain('"'.$call.'/twohead?'.$outer.'"')
        // The outer row action's own url names no outer row.
        ->and(json_encode($this->get('/ntc', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json(), JSON_UNESCAPED_SLASHES))->toContain('"'.$call.'/open/{key}"');
});

/** An inner table scoped to its owner, the outer row it is lent: another owner's rows are out of its query. */
class NtcOwnedPage extends Page
{
    protected function content(): array
    {
        return [Table::make('outer')->query(NtcThing::query()->where('level', 0))->columns([TextColumn::make('name')])->recordActions([
            Action::make('Open')->key('open')->modalContent([
                Table::make('owned')
                    ->query(NtcThing::query()->where('level', 1))
                    ->modifyQueryUsing(static fn (Builder $query, ?NtcThing $record = null): Builder => $query->where('parent_id', $record?->getKey()))
                    ->columns([TextColumn::make('name')])
                    ->recordActions([ntcAction('ownedrow')])
                    ->toolbarActions([BulkAction::make('Ownedbulk')->key('ownedbulk')->action(static function (iterable $records): void {
                        foreach ($records as $record) {
                            NtcLog::$log[] = 'ownedbulk:'.$record->getAttribute('name');
                        }
                    })]),
            ]),
        ])];
    }
}

it('finds an inner row through its owner\'s query, so another owner\'s rows answer 404 and a selection runs only the owner\'s', function (): void {
    NtcThing::query()->whereKey(3)->update(['parent_id' => 1]);
    NtcThing::insert([['id' => 9, 'name' => 'b', 'level' => 0, 'parent_id' => null], ['id' => 7, 'name' => 'b1', 'level' => 1, 'parent_id' => 9]]);
    $call = '/ntco/'.Page::CALL_SEGMENT.'/';
    $outer = static fn (string $key): string => Page::CALL_OUTER.'='.rawurlencode((string) json_encode([$key]));

    expect($this->post($call.'ownedrow/7?'.$outer('1'))->status())->toBe(404)
        ->and(NtcLog::$log)->toBe([])
        ->and($this->post($call.'ownedrow/3?'.$outer('1'))->status())->toBe(302)
        ->and($this->post($call.'ownedbulk?bulk=1&'.$outer('1'), ['mode' => 'explicit', 'records' => ['3', '7']])->status())->toBe(302)
        ->and($this->post($call.'ownedbulk?bulk=1&'.$outer('9'), ['mode' => 'all'])->status())->toBe(302)
        ->and(NtcLog::$log)->toBe(['ownedrow:a1', 'ownedbulk:a1', 'ownedbulk:b1']);
});
