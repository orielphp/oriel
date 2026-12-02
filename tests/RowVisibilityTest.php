<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A row action's own visibility reads the row it draws for, as v5 asks it at draw time, and a
 * round trip that would need a row further out than the nearest outer one answers nothing.
 */

final class RvProject extends Model
{
    protected $table = 'rv_projects';

    public $timestamps = false;

    protected $guarded = [];
}

final class RvTask extends Model
{
    protected $table = 'rv_tasks';

    public $timestamps = false;

    protected $guarded = [];
}

function rvLive(string $key): Action
{
    return Action::make(ucfirst($key))->key($key)->action('/rv/'.$key)->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]);
}

function rvNotClosed(): Closure
{
    return fn (RvProject $record): bool => $record->getAttribute('code') !== 'closed';
}

function rvTasks(string $id, array $rowActions): Table
{
    return Table::make($id)->queryStringIdentifier($id)->query(RvTask::query())->columns([TextColumn::make('title')])->recordActions($rowActions);
}

class RvPage extends Page
{
    protected function shape(): string
    {
        return 'reader';
    }

    protected function content(): array
    {
        $projects = fn (array $rowActions): Table => Table::make('projects')->query(RvProject::query())->columns([TextColumn::make('name')])->recordActions($rowActions);
        $deep = fn (): Table => rvTasks('subtasks', [rvLive('deeplive'), Action::make('Retitle')->key('retitle')->action('/rv/retitle/{key}')->schema([TextInput::make('title')->default(fn (?RvTask $record): ?string => $record?->getAttribute('title'))])]);

        return match ($this->shape()) {
            // A row action asking the row it draws for, with a live action in its modal.
            'reader' => [$projects([Action::make('Open')->key('open')->visible(rvNotClosed())->modalContent([rvLive('inside')])])],
            // Two tables deep under an outer row action reading its row.
            'reader-deep' => [$projects([Action::make('Open')->key('open')->visible(rvNotClosed())->modalContent([
                rvTasks('tasks', [Action::make('Peek')->key('peek')->modalContent([$deep()])]),
            ])])],
            // Two tables deep under a layout reading the outermost row.
            'layout-deep' => [$projects([Action::make('Open')->key('open')->modalContent([
                Section::make('Tasks')->visible(rvNotClosed())->schema([
                    rvTasks('tasks', [Action::make('Peek')->key('peek')->modalContent([$deep()])]),
                ]),
            ])])],
            // The positive control: a pinned outer row action lends its record to the layout.
            'pinned-deep' => [$projects([Action::make('Open')->key('open')->record(RvProject::query()->where('name', 'Apollo')->firstOrFail())->modalContent([
                Section::make('Tasks')->visible(rvNotClosed())->schema([
                    rvTasks('tasks', [Action::make('Peek')->key('peek')->modalContent([$deep()])]),
                ]),
            ])])],
            // A pinned opener further in lends its record to the layout after it.
            'pinned-mid-deep' => [$projects([Action::make('Open')->key('open')->modalContent([
                Action::make('Mid')->key('mid')->record(RvProject::query()->where('name', 'Apollo')->firstOrFail())->modalContent([
                    Section::make('Tasks')->visible(rvNotClosed())->schema([
                        rvTasks('tasks', [Action::make('Peek')->key('peek')->modalContent([$deep()])]),
                    ]),
                ]),
            ])])],
            'plain-deep' => [$projects([Action::make('Open')->key('open')->modalContent([
                rvTasks('tasks', [Action::make('Peek')->key('peek')->modalContent([$deep()])]),
            ])])],
        };
    }
}

final class RvReaderPage extends RvPage {}

final class RvReaderDeepPage extends RvPage
{
    protected function shape(): string
    {
        return 'reader-deep';
    }
}

final class RvLayoutDeepPage extends RvPage
{
    protected function shape(): string
    {
        return 'layout-deep';
    }
}

final class RvPinnedDeepPage extends RvPage
{
    protected function shape(): string
    {
        return 'pinned-deep';
    }
}

final class RvPinnedMidDeepPage extends RvPage
{
    protected function shape(): string
    {
        return 'pinned-mid-deep';
    }
}

final class RvPlainDeepPage extends RvPage
{
    protected function shape(): string
    {
        return 'plain-deep';
    }
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function rvScope(mixed $test, string $uri, array $payload): ?array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/** @return array<string, mixed> */
function rvRetitle(RvTask $row, RvTask $outer): array
{
    return ['state' => ['title' => ''], 'updated' => null, 'action' => 'retitle', Page::REACTIVE_RECORD_KEY => (string) $row->getKey(), Page::REACTIVE_OUTER_RECORDS_KEY => [(string) $outer->getKey()]];
}

beforeEach(function (): void {
    Schema::create('rv_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Schema::create('rv_tasks', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Page::route('rv', RvReaderPage::class);
    Page::route('rv-deep', RvReaderDeepPage::class);
    Page::route('rv-layout-deep', RvLayoutDeepPage::class);
    Page::route('rv-plain-deep', RvPlainDeepPage::class);
    Page::route('rv-pinned-deep', RvPinnedDeepPage::class);
    Page::route('rv-pinned-mid-deep', RvPinnedMidDeepPage::class);
});

it('answers a live action under a row action that reads its row, for the row it names', function (): void {
    $apollo = RvProject::create(['name' => 'Apollo']);
    $closed = RvProject::create(['name' => 'Closed', 'code' => 'closed']);
    $live = fn (RvProject $row): array => ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'inside', Page::REACTIVE_RECORD_KEY => (string) $row->getKey()];

    expect(rvScope($this, '/rv', $live($apollo))['key'] ?? null)->toBe('inside')
        ->and(rvScope($this, '/rv', $live($closed)))->toBeNull();
});

/** @return array<string, mixed> */
function rvRetitleDeep(RvTask $row, string ...$chain): array
{
    return [...rvRetitle($row, $row), Page::REACTIVE_OUTER_RECORDS_KEY => $chain];
}

it('answers two tables deep only for a chain naming every outer row, asking the outermost row action of the outermost row', function (): void {
    $apollo = RvProject::create(['name' => 'Apollo']);
    $closed = RvProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RvTask::create(['title' => 'Brief']);
    $chain = fn (RvProject $project): array => rvRetitleDeep($task, (string) $project->getKey(), (string) $task->getKey());

    expect(rvScope($this, '/rv-deep', $chain($apollo))['children'][0]['props']['default'] ?? null)->toBe('Brief')
        ->and(rvScope($this, '/rv-deep', $chain($closed)))->toBeNull()
        // One key names one row of two, so nothing answers, whatever the page draws.
        ->and(rvScope($this, '/rv-deep', rvRetitle($task, $task)))->toBeNull()
        ->and(rvScope($this, '/rv-plain-deep', rvRetitle($task, $task)))->toBeNull()
        ->and(rvScope($this, '/rv-plain-deep', $chain($closed))['children'][0]['props']['default'] ?? null)->toBe('Brief');
});

it('answers two tables deep under a layout reading the outermost row for the chain that names it', function (): void {
    $apollo = RvProject::create(['name' => 'Apollo']);
    $closed = RvProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RvTask::create(['title' => 'Brief']);
    $chain = fn (RvProject $project): array => rvRetitleDeep($task, (string) $project->getKey(), (string) $task->getKey());

    expect(rvScope($this, '/rv-layout-deep', $chain($apollo))['children'][0]['props']['default'] ?? null)->toBe('Brief')
        ->and(rvScope($this, '/rv-layout-deep', $chain($closed)))->toBeNull()
        ->and(rvScope($this, '/rv-layout-deep', rvRetitle($task, $task)))->toBeNull();
});

it('answers nothing for a live action that names no row, under a layout reading a row no key names', function (): void {
    RvProject::create(['name' => 'Apollo']);
    $task = RvTask::create(['title' => 'Brief']);
    $live = ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'deeplive'];

    expect(rvScope($this, '/rv-layout-deep', $live))->toBeNull()
        ->and(rvScope($this, '/rv-plain-deep', $live)['key'] ?? null)->toBe('deeplive');
});

it('answers under a layout reading a row a pinned outer row action lends', function (): void {
    RvProject::create(['name' => 'Apollo']);
    $task = RvTask::create(['title' => 'Brief']);
    $live = ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'deeplive'];

    expect(rvScope($this, '/rv-pinned-deep', $live)['key'] ?? null)->toBe('deeplive');
});

it('answers under a layout reading a row a pinned opener further in lends', function (): void {
    RvProject::create(['name' => 'Apollo']);
    RvTask::create(['title' => 'Brief']);

    expect(rvScope($this, '/rv-pinned-mid-deep', ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'deeplive'])['key'] ?? null)->toBe('deeplive');
});
