<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Text;

/*
 * ADR-0114 inside a table row's modal (review round one, F2): a nested action whose only record
 * reader is its mountUsing() is handed the row's record, behind the row's own visibility, and the
 * row modal around it is not withheld for a closure it never draws.
 */

final class MurProject extends Model
{
    protected $table = 'mur_projects';

    public $timestamps = false;

    protected $guarded = [];
}

final class MurSpy
{
    /** @var list<mixed> */
    public static array $mounted = [];
}

class MurPage extends Page
{
    protected function content(): array
    {
        $rename = Action::make('Rename')->key('rename')->action('/mur/rename/{key}');

        if (request()->query('plain') !== '1') {
            $rename->hiddenForRecord(fn (MurProject $record): bool => $record->getAttribute('code') === 'secret');
        }

        return [Table::make('projects')->query(MurProject::query())->columns([TextColumn::make('name')])->recordActions([
            $rename
                ->schema([TextInput::make('name')])
                ->extraModalFooterActions([
                    Action::make('Audit')->key('audit')->action('/mur/audit')->mountUsing(function (?Model $record, ?MountedAction $parentAction): void {
                        MurSpy::$mounted[] = $record?->getAttribute('name');
                    })->schema([TextInput::make('note')]),
                ]),
            Action::make('Tag')
                ->key('tag')
                ->action('/mur/tag/{key}')
                ->schema([TextInput::make('label')])
                ->extraModalFooterActions([self::sharedReader()]),
        ])];
    }

    // Review round two, N5: one closure instance both drawn and mounted. Undeclared return, since
    // a mount closure declaring one is refused.
    private static function sharedReader(): Action
    {
        $reads = fn (?Model $record) => $record?->getAttribute('code') !== 'hide';

        return Action::make('Shared')->key('shared')->action('/mur/shared')->visible($reads)->mountUsing($reads)->schema([TextInput::make('x')]);
    }
}

/** @param array<string, mixed> $payload */
function murScope(mixed $test, array $payload): ?array
{
    return $test->post('/mur/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function murFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = murFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    MurSpy::$mounted = [];
    Schema::create('mur_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Page::route('mur', MurPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('mur_projects');
});

it('draws the row modal whole when only a nested mountUsing() reads the record, and has the nested action fetch its row', function (): void {
    MurProject::create(['name' => 'Apollo']);

    $envelope = $this->get('/mur?plain=1', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $rename = murFind($envelope, 'rename');

    expect($rename['props'])->not->toHaveKey('record')
        ->and($rename['children'])->not->toBeEmpty()
        ->and(murFind($rename, 'audit')['props']['record'])->toBe('{key}')
        // Review round two, N1: withheld until its row is named, it still opens only on its mount pass.
        ->and(murFind($rename, 'audit')['props']['opensAfterMount'] ?? false)->toBeTrue();
});

it('still withholds the row modal for a closure it draws, when the same closure is also the mount', function (): void {
    MurProject::create(['name' => 'Apollo']);

    $tag = murFind($this->get('/mur', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), 'tag');

    expect($tag['props']['record'] ?? null)->toBe('{key}');
});

it('hands mountUsing() the row\'s record on a mount pass naming it', function (): void {
    $apollo = MurProject::create(['name' => 'Apollo']);

    murScope($this, ['state' => ['note' => ''], 'updated' => null, 'action' => 'audit', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey(), Page::REACTIVE_OPENING_KEY => ['note'], Page::REACTIVE_MOUNTING_KEY => true]);

    expect(MurSpy::$mounted)->toBe(['Apollo']);
});

it('runs no mountUsing() for a row whose modal around it is hidden for that record', function (): void {
    $secret = MurProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(murScope($this, ['state' => ['note' => ''], 'updated' => null, 'action' => 'audit', Page::REACTIVE_RECORD_KEY => (string) $secret->getKey(), Page::REACTIVE_OPENING_KEY => ['note'], Page::REACTIVE_MOUNTING_KEY => true]))->toBeNull()
        ->and(MurSpy::$mounted)->toBe([]);
});

// Review round three, R1: forwarding the row's scope to the modal's content made a formless content
// action reading $record refuse, so the row modal itself failed to open. The content keeps the
// record its row modal lends it.
class MurPeekPage extends Page
{
    protected function content(): array
    {
        return [Table::make('projects')->query(MurProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/mur/rename/{key}')
                ->schema([TextInput::make('name')->default(fn (?MurProject $record): ?string => $record?->getAttribute('name'))])
                ->modalContent([
                    Action::make('Peek')->key('peek')->modalContent([Text::make()->content(fn (?Model $record): string => 'Peek at '.$record?->getAttribute('name'))]),
                ]),
        ])];
    }
}

it('opens a row modal whose content holds a formless action reading the lent record', function (): void {
    Page::route('mur-peek', MurPeekPage::class);
    $apollo = MurProject::create(['name' => 'Apollo']);

    $scope = $this->post('/mur-peek/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect(json_encode($scope))->toContain('Peek at Apollo');
});
