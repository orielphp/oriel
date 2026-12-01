<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/*
 * v5's custom data table resolves a row action's record as getRecords()[$key]
 * (tables/src/Concerns/HasRecords.php:190-192) whenever the action is mounted, so its modal reads
 * the array row as a query table's modal reads its model: on the mount pass as well as the call.
 */
final class RrmLog
{
    /** @var list<mixed> */
    public static array $log = [];
}

class RrmPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('trees')
                ->records([['_key' => 'a', 'name' => 'Alder', 'locked' => true], ['_key' => 'b', 'name' => 'Birch', 'locked' => false]])
                ->columns([TextColumn::make('name')])
                ->recordActions([
                    Action::make('Rename')->key('rename')
                        ->hidden(fn (array $record): bool => $record['locked'])
                        ->schema([TextInput::make('name')->default(fn (?array $record): ?string => $record['name'] ?? null)])
                        ->action(static function (array $record, array $data): void {
                            RrmLog::$log[] = $record['name'].'>'.$data['name'];
                        }),
                    Action::make('Peek')->key('peek')
                        ->modalContent([Text::make()->content(fn (?array $record): string => 'Peek at '.($record['name'] ?? 'nothing'))])
                        ->modalSubmitAction(false),
                ]),
        ];
    }
}

class RrmAuthorizedPage extends Page
{
    protected function content(): array
    {
        return [
            Table::make('trees')
                ->records([['_key' => 'a', 'name' => 'Alder'], ['_key' => 'b', 'name' => 'Birch']])
                ->columns([TextColumn::make('name')])
                ->recordActions([
                    Action::make('Fell')->key('fell')
                        ->authorize('fell-tree')
                        ->action(static function (array $record): void {
                            RrmLog::$log[] = $record['name'];
                        }),
                ]),
        ];
    }
}

/** @return array<string, mixed>|null */
function rrmFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rrmFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @return array<string, mixed>|null */
function rrmMount(mixed $test, string $action, string $key): ?array
{
    return $test->post('/rrm/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, Page::REACTIVE_RECORD_KEY => $key, Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

beforeEach(function (): void {
    RrmLog::$log = [];
    Page::route('rrm', RrmPage::class);
    Page::route('rrm-auth', RrmAuthorizedPage::class);
});

it('withholds a records() row modal reading $record and answers its mount pass against the array row', function (): void {
    $envelope = $this->get('/rrm', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    expect(rrmFind($envelope, 'rename')['props']['record'] ?? null)->toBe('{key}')
        ->and(rrmMount($this, 'rename', 'b')['children'][0]['props']['default'] ?? null)->toBe('Birch')
        ->and(json_encode(rrmMount($this, 'peek', 'b')))->toContain('Peek at Birch');
});

it('answers no mount pass for a records() row the action is hidden for, or a key no row carries', function (): void {
    expect(rrmMount($this, 'rename', 'a'))->toBeNull()
        ->and(rrmMount($this, 'rename', 'z'))->toBeNull();
});

it('still runs the row closure on the call route with the array row', function (): void {
    $this->flushSession()->from('/rrm')->post('/rrm/'.Page::CALL_SEGMENT.'/rename/b', ['name' => 'Beech'])->assertRedirect();

    expect(RrmLog::$log)->toBe(['Birch>Beech']);
});

it('answers 404 on the call route for a records() row the action is hidden for, or a key no row carries', function (): void {
    $this->flushSession()->from('/rrm')->post('/rrm/'.Page::CALL_SEGMENT.'/rename/a', ['name' => 'Ash'])->assertNotFound();
    $this->flushSession()->from('/rrm')->post('/rrm/'.Page::CALL_SEGMENT.'/rename/z', ['name' => 'Ash'])->assertNotFound();

    expect(RrmLog::$log)->toBe([]);
});

it('asks an ability of the records() row, as v5 hands the array to the gate, on the draw and the call', function (): void {
    Gate::define('fell-tree', static fn (?object $user, array $row): bool => $row['name'] === 'Alder');

    preg_match('/"rows":(\[.*?\]),"pagination"/', $this->get('/rrm-auth', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->getContent(), $match);
    $rows = json_decode($match[1], true);

    expect(array_map(static fn (array $row): bool => in_array('fell', $row['_hiddenActions'] ?? [], true), $rows))->toBe([false, true]);

    $this->flushSession()->from('/rrm-auth')->post('/rrm-auth/'.Page::CALL_SEGMENT.'/fell/b')->assertForbidden();
    $this->flushSession()->from('/rrm-auth')->post('/rrm-auth/'.Page::CALL_SEGMENT.'/fell/a')->assertRedirect();

    expect(RrmLog::$log)->toBe(['Alder']);
});
