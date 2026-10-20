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
 * A group member hidden for one row is drawn away from that row (the row's _hiddenActions names
 * it), and a request that forges its mount for that row is refused as it is for a lone row action:
 * the group's own visibility for the row says nothing about the member.
 */

final class RgmProject extends Model
{
    protected $table = 'rgm_projects';

    public $timestamps = false;

    protected $guarded = [];
}

class RgmPage extends Page
{
    protected function content(): array
    {
        $secret = fn (RgmProject $record): bool => $record->getAttribute('code') === 'secret';

        return [Table::make('projects')->query(RgmProject::query())->columns([TextColumn::make('name')])->recordActions([
            ActionGroup::make([
                Action::make('Rename')->key('rename')->action('/rgm/rename/{key}')->hidden($secret)->schema([TextInput::make('name')]),
                ActionGroup::make([
                    Action::make('Tag')->key('tag')->action('/rgm/tag/{key}')->hidden($secret)->schema([TextInput::make('label')]),
                ])->label('More')->key('more'),
                Action::make('Open')->key('open')->action('/rgm/open/{key}')->schema([TextInput::make('note')->default(fn (?RgmProject $record): ?string => $record?->getAttribute('name'))]),
            ])->key('menu'),
            ActionGroup::make([
                Action::make('Note')->key('note')->action('/rgm/note/{key}')->hidden(fn (RgmProject $record): bool => false)->schema([TextInput::make('text')]),
            ])->key('locked-menu')->visible(fn (RgmProject $record): bool => $record->getAttribute('code') !== 'secret'),
        ])];
    }
}

class RgmKeylessPage extends Page
{
    protected function content(): array
    {
        $member = Action::make()->label(fn (): string => 'Rename')->action('/rgm/rename/{key}')->schema([TextInput::make('name')]);

        if (request()->query('key') !== null) {
            $member->key('rename');
        }

        $group = ActionGroup::make([$member])->key('menu');

        if (request()->query('perRow') === '1') {
            $group->visible(fn (RgmProject $record): bool => $record->getAttribute('code') !== 'secret');
        }

        return [Table::make('projects')->query(RgmProject::query())->columns([TextColumn::make('name')])->recordActions([
            $group,
        ])];
    }
}

/** @return array<string, mixed>|null */
function rgmScope(mixed $test, string $action, ?Model $record): ?array
{
    return $test->post('/rgm/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => $action, ...($record === null ? [] : [Page::REACTIVE_RECORD_KEY => (string) $record->getKey()])]], [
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
function rgmTable(array $tree): ?array
{
    if (($tree['type'] ?? null) === 'table') {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = rgmTable($value)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    Schema::create('rgm_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Page::route('rgm', RgmPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('rgm_projects');
});

it('names the members a row hides in its reserved key, and only on that row', function (): void {
    RgmProject::create(['name' => 'Apollo']);
    RgmProject::create(['name' => 'Secret', 'code' => 'secret']);

    $rows = rgmTable($this->get('/rgm', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'))['props']['rows'];

    expect($rows[0])->not->toHaveKey('_hiddenActions')
        ->and($rows[1]['_hiddenActions'])->toBe(['rename', 'more', 'locked-menu']);
});

it('refuses to mount a member the row hides, through a group and a nested group, and mounts it for a row that does not', function (string $member): void {
    $open = RgmProject::create(['name' => 'Apollo']);
    $secret = RgmProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rgmScope($this, $member, $open))->not->toBeNull()
        ->and(rgmScope($this, $member, $secret))->toBeNull();
})->with(['a member of the group' => 'rename', 'a member of a nested group' => 'tag']);

it('still mounts a member of the same group that the row keeps', function (): void {
    $open = RgmProject::create(['name' => 'Apollo']);
    $secret = RgmProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rgmScope($this, 'open', $open))->not->toBeNull()
        ->and(rgmScope($this, 'open', $secret))->not->toBeNull();
});

it('refuses to mount a member the row keeps when the group around it is hidden for that row', function (): void {
    $open = RgmProject::create(['name' => 'Apollo']);
    $secret = RgmProject::create(['name' => 'Secret', 'code' => 'secret']);

    expect(rgmScope($this, 'note', $open))->not->toBeNull()
        ->and(rgmScope($this, 'note', $secret))->toBeNull();
});

it('refuses to render a keyless form member inside a group that hides per row, until it is keyed', function (): void {
    $this->withoutExceptionHandling();
    Page::route('rgm-keyless', RgmKeylessPage::class);

    expect(fn () => $this->get('/rgm-keyless?perRow=1', ['X-Inertia' => 'true']))->toThrow(LogicException::class, 'fetches its row\'s record');

    $this->get('/rgm-keyless?perRow=1&key=rename', ['X-Inertia' => 'true'])->assertOk();
    $this->get('/rgm-keyless?perRow=0', ['X-Inertia' => 'true'])->assertOk();
});
