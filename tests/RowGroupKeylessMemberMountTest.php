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
use Oriel\Oriel\Schema\Components\Text;

/*
 * A member that reads nothing, inside a group that hides itself for one row, is not mountable for
 * that row. The member's own request names no row unless something above it asks the row's
 * visibility, so the page had no row to ask the group about and answered the mount.
 */

final class RgkProject extends Model
{
    protected $table = 'rgk_projects';

    public $timestamps = false;

    protected $guarded = [];
}

class RgkPage extends Page
{
    protected function content(): array
    {
        $coded = fn (RgkProject $record): bool => $record->getAttribute('code') === 'secret';

        $late = ActionGroup::make([Action::make('Late')->key('late-wrap')->action('/rgk/late/{key}')->schema([TextInput::make('q')])->extraModalFooterActions([
            Action::make('Late inner')->key('late-inner')->action('/rgk/late-inner/{key}')->schema([TextInput::make('q')->live()->afterStateUpdated(fn (): null => null)]),
        ])])->key('late-menu');

        $live = fn (string $label, string $key): Action => Action::make($label)->key($key)->action("/rgk/{$key}/{key}")->schema([TextInput::make('q')->live()->afterStateUpdated(fn (): null => null)]);

        $table = Table::make('projects')->query(RgkProject::query())->columns([TextColumn::make('name')])->recordActions([
            ActionGroup::make([
                $live('Ping', 'ping'),
                ActionGroup::make([$live('Deep', 'deep')])->label('Deeper')->key('deeper'),
                Action::make('Wrap')->key('wrap')->action('/rgk/wrap/{key}')->schema([TextInput::make('q')])->extraModalFooterActions([$live('Inner', 'inner'), Action::make('Check')->key('check')->modalHeading('Check')->modalContent([Text::make('Checked.')])->mountUsing(fn (): null => null)]),
            ])->key('gated')->visible($coded),
            ActionGroup::make([
                ActionGroup::make([$live('Pong', 'pong')])->label('Gated inside')->key('gated-inside')->visible($coded),
            ])->key('outer'),
            ActionGroup::make([$live('Open', 'open')])->key('open-menu'),
            ActionGroup::make([$live('Pin', 'pin')->record(RgkProject::make(['name' => 'Pinned']))])->key('pinned')->visible($coded),
            $late,
        ]);

        // Chained after the table registered it.
        $late->visible($coded);

        return [$table];
    }
}

/** @return array<string, mixed>|null */
function rgkScope(mixed $test, string $action, ?Model $record): ?array
{
    return $test->post('/rgk/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, ...($record === null ? [] : [Page::REACTIVE_RECORD_KEY => (string) $record->getKey()])]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

beforeEach(function (): void {
    Schema::create('rgk_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Page::route('rgk', RgkPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('rgk_projects');
});

it('refuses to mount a member that reads nothing when the group around it hides for the row, and mounts it for a row that keeps the group', function (string $member): void {
    $kept = RgkProject::create(['name' => 'Apollo', 'code' => 'secret']);
    $hidden = RgkProject::create(['name' => 'Gemini']);

    expect(rgkScope($this, $member, $kept))->not->toBeNull()
        ->and(rgkScope($this, $member, $hidden))->toBeNull();
})->with([
    'a member with a live field' => 'ping',
    'a member of a nested group' => 'deep',
    'a member of a group inside a group that hides' => 'pong',
    'an action drawn in the modal of a member' => 'inner',
    'a formless mounter drawn in the modal of a member' => 'check',
    'a member pinned to a record of its own' => 'pin',
    'an action drawn in the modal of a member of a group chained after the table' => 'late-inner',
]);

it('mounts a member that reads nothing, whichever row, when no group around it hides per row', function (): void {
    $kept = RgkProject::create(['name' => 'Apollo', 'code' => 'secret']);
    $hidden = RgkProject::create(['name' => 'Gemini']);

    expect(rgkScope($this, 'open', $kept))->not->toBeNull()
        ->and(rgkScope($this, 'open', $hidden))->not->toBeNull();
});

it('names the row on a member a group hides per row, and on nothing else', function (): void {
    RgkProject::create(['name' => 'Apollo']);

    $collect = function (mixed $node) use (&$collect): array {
        if (! is_array($node)) {
            return [];
        }

        $found = isset($node['key']) && is_string($node['key']) ? [$node['key'] => $node] : [];

        foreach ($node as $child) {
            $found = [...$found, ...$collect($child)];
        }

        return $found;
    };

    $nodes = $collect($this->get('/rgk', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    expect($nodes['ping']['props']['record'])->toBe('{key}')
        ->and($nodes['deep']['props']['record'])->toBe('{key}')
        ->and($nodes['pong']['props']['record'])->toBe('{key}')
        ->and($nodes['open']['props'])->not->toHaveKey('record');
});
