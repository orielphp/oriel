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
        return [Table::make('projects')->query(MurProject::query())->columns([TextColumn::make('name')])->recordActions([
            Action::make('Rename')
                ->key('rename')
                ->action('/mur/rename/{key}')
                ->hiddenForRecord(fn (MurProject $record): bool => $record->getAttribute('code') === 'secret')
                ->schema([TextInput::make('name')])
                ->modalContent([
                    Action::make('Inspect')->key('inspect')->action('/mur/inspect')->mountUsing(function (?Model $record): void {
                        MurSpy::$mounted[] = 'inspect:'.$record?->getAttribute('name');
                    })->schema([TextInput::make('finding')]),
                ])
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

    // Review round two, N5: one closure instance both drawn and mounted.
    private static function sharedReader(): Action
    {
        $reads = fn (?Model $record): bool => $record?->getAttribute('code') !== 'hide';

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

    $envelope = $this->get('/mur', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $rename = murFind($envelope, 'rename');

    expect($rename['props'])->not->toHaveKey('record')
        ->and($rename['children'])->not->toBeEmpty()
        ->and(murFind($rename, 'audit')['props']['record'])->toBe('{key}')
        // Review round two, N1: withheld until its row is named, it still opens only on its mount pass.
        ->and(murFind($rename, 'audit')['props']['opensAfterMount'] ?? false)->toBeTrue();
});

it('treats a nested action in the row modal\'s content as the row\'s too', function (): void {
    $apollo = MurProject::create(['name' => 'Apollo']);

    $envelope = $this->get('/mur', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    murScope($this, ['state' => ['finding' => ''], 'updated' => null, 'action' => 'inspect', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey(), Page::REACTIVE_OPENING_KEY => ['finding'], Page::REACTIVE_MOUNTING_KEY => true]);

    expect(murFind($envelope, 'inspect')['props']['record'] ?? null)->toBe('{key}')
        ->and(murFind($envelope, 'inspect')['props']['opensAfterMount'] ?? false)->toBeTrue()
        ->and(MurSpy::$mounted)->toBe(['inspect:Apollo']);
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
