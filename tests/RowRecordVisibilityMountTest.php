<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;

/*
 * An action that hides itself per row through hiddenForRecord() or visibleForRecord() is refused a
 * forged mount for the row that hides it, at the top level, as a group member and as the only
 * member of a group (audit M8). Each refusal sits beside a row that keeps the action and mounts.
 */
final class RrvProject extends Model
{
    protected $table = 'rrv_projects';

    public $timestamps = false;

    protected $guarded = [];
}

class RrvPage extends Page
{
    protected function content(): array
    {
        $secret = fn (RrvProject $record): bool => $record->getAttribute('code') === 'secret';
        $form = fn (): array => [TextInput::make('name')];

        $recordActions = [
            Action::make('Rename')->key('rename')->action('/rrv/rename/{key}')->hiddenForRecord($secret)->schema($form()),
            Action::make('Show')->key('show')->action('/rrv/show/{key}')->visibleForRecord(fn (RrvProject $record): bool => ! $secret($record))->schema($form()),
            ActionGroup::make([
                Action::make('Tag')->key('tag')->action('/rrv/tag/{key}')->hiddenForRecord($secret)->schema($form()),
            ])->key('solo'),
            ActionGroup::make([
                Action::make('Note')->key('note')->action('/rrv/note/{key}')->hiddenForRecord($secret)->schema($form()),
                Action::make('Open')->key('open')->action('/rrv/open/{key}')->schema([TextInput::make('name')->default(fn (?RrvProject $record): ?string => $record?->getAttribute('name'))]),
            ])->key('pair'),
        ];

        if (request()->query('keyless') === '1') {
            $recordActions = [Action::make()->label(fn (): string => 'Loose')->action('/rrv/loose/{key}')->hiddenForRecord($secret)->schema($form())];
        }

        return [Table::make('projects')->query(RrvProject::query())->columns([TextColumn::make('name')])->recordActions($recordActions)];
    }
}

beforeEach(function (): void {
    Schema::create('rrv_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Page::route('rrv', RrvPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('rrv_projects');
});

function rrvMount(mixed $test, string $action, Model $record): ?array
{
    return $test->post('/rrv/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, Page::REACTIVE_RECORD_KEY => (string) $record->getKey()]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

it('refuses a forged mount for the row a per record visibility hides, and mounts it for a row that keeps it', function (string $action): void {
    $open = RrvProject::create(['name' => 'Apollo']);
    $secret = RrvProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rrvMount($this, $action, $open))->not->toBeNull()
        ->and(rrvMount($this, $action, $secret))->toBeNull();
})->with([
    'hiddenForRecord at the top level' => 'rename',
    'visibleForRecord at the top level' => 'show',
    'hiddenForRecord as the only member of a group' => 'tag',
    'hiddenForRecord as a member of a group' => 'note',
]);

it('still mounts a member the row keeps, beside the member it hides', function (): void {
    $secret = RrvProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rrvMount($this, 'open', $secret))->not->toBeNull()
        ->and(rrvMount($this, 'note', $secret))->toBeNull();
});

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function rrvFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rrvFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

it('names its row on the wire, so the client has one to ask about', function (string $key): void {
    RrvProject::create(['name' => 'Apollo']);

    $envelope = $this->get('/rrv', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    expect(rrvFind($envelope, $key)['props']['record'] ?? null)->toBe('{key}');
})->with(['rename', 'show', 'tag', 'note']);

it('keeps refusing a per record action that has no key, as it did before the gate widened', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/rrv?keyless=1', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'must carry key()');
});
