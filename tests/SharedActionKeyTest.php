<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * v5 resolves a page's own actions apart from its table's (actions/src/Concerns/InteractsWithActions.php:610-611
 * mounts an action whose context names the table through resolveTableAction()), so a page header action and a
 * table action may share a key, on the reactive round trip as on the call route.
 */
class SkrPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Rename')->key('rename')->action('/x')->schema([
                TextInput::make('name')->live()->afterStateUpdated(fn (Set $set) => $set('echo', 'page')),
                TextInput::make('echo'),
            ]),
            Table::make('t')->records([['_key' => 'a', 'name' => 'Alder']])->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')->action('/x')->schema([
                    TextInput::make('name')->default(fn (?array $record): ?string => $record['name'] ?? null)->live()->afterStateUpdated(fn (Set $set) => $set('echo', 'table')),
                    TextInput::make('echo'),
                ]),
            ]),
        ];
    }
}

/** @return list<array<string, mixed>> */
function skrActions(array $tree): array
{
    $found = ($tree['key'] ?? null) === 'rename' ? [$tree] : [];

    foreach ($tree as $value) {
        if (is_array($value)) {
            $found = [...$found, ...skrActions($value)];
        }
    }

    return $found;
}

/** @return array<string, mixed>|null */
function skrScope(mixed $test, array $payload): ?array
{
    return $test->post('/skr/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

beforeEach(fn () => Page::route('skr', SkrPage::class));

it('draws a page action and a table action sharing a key, the table\'s named apart for its round trip', function (): void {
    $actions = skrActions($this->get('/skr', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'));

    expect($actions)->toHaveCount(2)
        ->and($actions[0]['props'])->not->toHaveKey('reactiveKey')
        ->and($actions[1]['props']['reactiveKey'] ?? null)->toBe('table:rename');
});

it('answers each round trip with the action it names, the page\'s by its key and the table\'s by its own name', function (): void {
    $page = skrScope($this, ['state' => ['name' => 'x', 'echo' => ''], 'updated' => 'name', 'action' => 'rename']);
    $table = skrScope($this, ['state' => ['name' => 'x', 'echo' => ''], 'updated' => 'name', 'action' => 'table:rename', Page::REACTIVE_RECORD_KEY => 'a']);

    expect(json_encode($page))->toContain('"page"')->not->toContain('"table"')
        ->and(json_encode($table))->toContain('"table"')->not->toContain('"page"');
});
