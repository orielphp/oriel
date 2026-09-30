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
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Table;

/*
 * A table drawn in a row modal names the outer row when whatever opens it is asked per row. That is
 * read when a request asks and not when the table took the opener, so a condition chained onto the
 * opener or its group afterwards still gates the inner action's round trips (audit L18).
 */

final class RlProject extends Model
{
    protected $table = 'rl_projects';

    public $timestamps = false;

    protected $guarded = [];
}

final class RlTask extends Model
{
    protected $table = 'rl_tasks';

    public $timestamps = false;

    protected $guarded = [];
}

class RlPage extends Page
{
    protected function shape(): string
    {
        return 'early';
    }

    protected function content(): array
    {
        $notClosed = fn (RlProject $record): bool => $record->getAttribute('code') !== 'closed';
        $inner = fn (): Table => Table::make('tasks')->queryStringIdentifier('tasks')->query(RlTask::query())->columns([TextColumn::make('title')])->recordActions([
            Action::make('Inner')->key('inner')->action('/rl/inner')->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)]),
        ]);
        $projects = fn (array $rowActions): Table => Table::make('projects')->query(RlProject::query())->columns([TextColumn::make('name')])->recordActions($rowActions);

        switch ($this->shape()) {
            case 'early':
                return [$projects([Action::make('Open')->key('open')->visible($notClosed)->modalContent([$inner()])])];
            case 'late-opener':
                $open = Action::make('Open')->key('open')->modalContent([$inner()]);
                $table = $projects([$open]);
                $open->visible($notClosed);

                return [$table];
            case 'late-group':
                $open = Action::make('Open')->key('open')->modalContent([$inner()]);
                $group = ActionGroup::make([$open])->key('menu');
                $table = $projects([$group]);
                $group->visible($notClosed);

                return [$table];
            case 'late-layout':
                $layout = Section::make('Tasks')->schema([$inner()]);
                $table = $projects([Action::make('Open')->key('open')->modalContent([$layout])]);
                $layout->visible($notClosed);

                return [$table];
            case 'late-layout-direct':
                $layout = Section::make('Live')->schema([Action::make('Direct')->key('direct')->action('/rl/direct')->schema([TextInput::make('body')->live()->afterStateUpdated(fn (): null => null)])]);
                $table = $projects([Action::make('Open')->key('open')->modalContent([$layout])]);
                $layout->visible($notClosed);

                return [$table];
            default:
                return [$projects([Action::make('Open')->key('open')->modalContent([$inner()])])];
        }
    }
}

final class RlEarlyPage extends RlPage {}

final class RlLateOpenerPage extends RlPage
{
    protected function shape(): string
    {
        return 'late-opener';
    }
}

final class RlLateGroupPage extends RlPage
{
    protected function shape(): string
    {
        return 'late-group';
    }
}

final class RlLateLayoutPage extends RlPage
{
    protected function shape(): string
    {
        return 'late-layout';
    }
}

final class RlLateLayoutDirectPage extends RlPage
{
    protected function shape(): string
    {
        return 'late-layout-direct';
    }
}

final class RlPlainPage extends RlPage
{
    protected function shape(): string
    {
        return 'plain';
    }
}

/** @return array<string, mixed>|null */
function rlScope(mixed $test, string $uri, RlTask $row, RlProject $outer): ?array
{
    $payload = ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'inner', Page::REACTIVE_RECORD_KEY => (string) $row->getKey(), Page::REACTIVE_OUTER_RECORD_KEY => (string) $outer->getKey()];

    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

beforeEach(function (): void {
    Schema::create('rl_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Schema::create('rl_tasks', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
    });
    Page::route('rl-early', RlEarlyPage::class);
    Page::route('rl-late-opener', RlLateOpenerPage::class);
    Page::route('rl-late-group', RlLateGroupPage::class);
    Page::route('rl-late-layout', RlLateLayoutPage::class);
    Page::route('rl-late-layout-direct', RlLateLayoutDirectPage::class);
    Page::route('rl-plain', RlPlainPage::class);
});

it('answers an inner action for the outer row the opener shows and not for the one it hides, however the condition was added', function (string $uri): void {
    $open = RlProject::create(['name' => 'Apollo']);
    $closed = RlProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RlTask::create(['title' => 'Brief']);

    expect(rlScope($this, $uri, $task, $open)['key'] ?? null)->toBe('inner')
        ->and(rlScope($this, $uri, $task, $closed))->toBeNull();
})->with(['set before the table took it' => '/rl-early', 'chained onto the opener after' => '/rl-late-opener', 'chained onto the group after' => '/rl-late-group', 'chained onto a layout on the way after' => '/rl-late-layout']);

it('answers an inner action for any outer row when nothing above it is asked per row', function (): void {
    $closed = RlProject::create(['name' => 'Closed', 'code' => 'closed']);
    $task = RlTask::create(['title' => 'Brief']);

    expect(rlScope($this, '/rl-plain', $task, $closed)['key'] ?? null)->toBe('inner');
});

it('answers an action directly under a layout only for the row the layout shows, however the condition was added', function (): void {
    $open = RlProject::create(['name' => 'Apollo']);
    $closed = RlProject::create(['name' => 'Closed', 'code' => 'closed']);
    $direct = fn (RlProject $row): array => ['state' => ['body' => 'x'], 'updated' => 'body', 'action' => 'direct', Page::REACTIVE_RECORD_KEY => (string) $row->getKey()];
    $post = fn (array $payload): ?array => $this->post('/rl-late-layout-direct/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], ['X-Inertia' => 'true', 'X-Inertia-Version' => '1', 'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP, 'X-Inertia-Partial-Component' => 'OrielPage'])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($post($direct($open))['key'] ?? null)->toBe('direct')
        ->and($post($direct($closed)))->toBeNull();
});
