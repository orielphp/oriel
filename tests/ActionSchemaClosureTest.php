<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

/*
 * v5's Action::schema(array|Closure|null) (actions/src/Concerns/HasSchema.php:26-31): the closure is
 * kept and evaluated by getSchema() (:45-89) when the action is mounted, with the action's own
 * injections, so a row action's closure sees its row. Oriel asks it when a walker first needs the
 * modal's children, and a closure asking for the record not before the action holds one.
 */
final class AscProject extends Model
{
    protected $table = 'asc_projects';

    public $timestamps = false;

    protected $guarded = [];
}

final class AscSpy
{
    /** @var list<string> */
    public static array $calls = [];
}

class AscPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Draft')->key('draft')
                ->schema(static function (array $arguments): array {
                    AscSpy::$calls[] = 'draft';

                    return [TextInput::make('title')->required()->default($arguments['seed'] ?? 'Untitled')];
                })
                ->action(static function (array $data): void {
                    AscSpy::$calls[] = 'saved:'.$data['title'];
                }),
            Table::make('projects')->query(AscProject::query())->columns([TextColumn::make('name')])->recordActions([
                Action::make('Rename')->key('rename')
                    ->schema(static function (AscProject $record): array {
                        AscSpy::$calls[] = 'rename:'.$record->getAttribute('name');

                        return [TextInput::make('name')->required()->default($record->getAttribute('name'))];
                    })
                    ->action(static function (AscProject $record, array $data): void {
                        $record->update(['name' => $data['name']]);
                    }),
            ]),
        ];
    }
}

/** @return array<string, mixed>|null */
function ascFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = ascFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    AscSpy::$calls = [];
    Schema::create('asc_projects', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
    });
    Page::route('asc', AscPage::class);
});

afterEach(function (): void {
    Schema::dropIfExists('asc_projects');
});

it('draws a header action\'s modal form from its schema closure, asked once with its arguments', function (): void {
    $node = Action::make('Draft')->action('/drafts')->arguments(['seed' => 'Plan'])->schema(static function (array $arguments): array {
        AscSpy::$calls[] = 'unit';

        return [TextInput::make('title')->default($arguments['seed'])];
    })->toNode();

    expect($node['children'][0]['props'])->toMatchArray(['name' => 'title', 'default' => 'Plan'])
        ->and(AscSpy::$calls)->toBe(['unit']);
});

it('draws a page header action\'s closure form and runs the closure against it on the call route, validated by its fields', function (): void {
    $envelope = $this->get('/asc', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    expect(ascFind($envelope, 'draft')['children'][0]['props']['name'] ?? null)->toBe('title');

    $this->flushSession()->from('/asc')->post('/asc/'.Page::CALL_SEGMENT.'/draft', ['title' => ''])->assertSessionHasErrors(['title']);
    $this->flushSession()->from('/asc')->post('/asc/'.Page::CALL_SEGMENT.'/draft', ['title' => 'Plan'])->assertSessionHasNoErrors();

    expect(AscSpy::$calls)->toContain('saved:Plan');
});

it('withholds a row action\'s closure form that asks for the record, never asking it without one, and builds it against the row named', function (): void {
    $apollo = AscProject::create(['name' => 'Apollo']);

    $envelope = $this->get('/asc', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $rename = ascFind($envelope, 'rename');

    expect($rename['props']['record'] ?? null)->toBe('{key}')
        ->and($rename)->not->toHaveKey('children')
        ->and(array_filter(AscSpy::$calls, static fn (string $call): bool => str_starts_with($call, 'rename:')))->toBe([]);

    $scope = $this->post('/asc/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => ['state' => [], 'updated' => null, 'action' => 'rename', Page::REACTIVE_RECORD_KEY => (string) $apollo->getKey(), Page::REACTIVE_OPENING_KEY => [], Page::REACTIVE_MOUNTING_KEY => true]], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);

    expect($scope['children'][0]['props']['default'])->toBe('Apollo');

    $this->flushSession()->from('/asc')->post('/asc/'.Page::CALL_SEGMENT.'/rename/'.$apollo->getKey(), ['name' => ''])->assertSessionHasErrors(['name']);
    $this->flushSession()->from('/asc')->post('/asc/'.Page::CALL_SEGMENT.'/rename/'.$apollo->getKey(), ['name' => 'Artemis'])->assertSessionHasNoErrors();

    expect($apollo->refresh()->getAttribute('name'))->toBe('Artemis');
});

it('asks the schema closure again when the action\'s record changes, and not again for the same record', function (): void {
    $apollo = AscProject::create(['name' => 'Apollo']);
    $gemini = AscProject::create(['name' => 'Gemini']);
    $action = Action::make('Rename')->action('/rename')->schema(static function (AscProject $record): array {
        AscSpy::$calls[] = 'rename:'.$record->getAttribute('name');

        return [TextInput::make('name')->default($record->getAttribute('name'))];
    });

    expect($action->record($apollo)->toNode()['children'][0]['props']['default'])->toBe('Apollo')
        ->and($action->toNode()['children'][0]['props']['default'])->toBe('Apollo')
        ->and($action->record($gemini)->toNode()['children'][0]['props']['default'])->toBe('Gemini')
        ->and(AscSpy::$calls)->toBe(['rename:Apollo', 'rename:Gemini']);
});

it('keeps the guards a schema array has: no url() and no confirmation beside a schema closure', function (): void {
    expect(fn (): Action => Action::make('A')->schema(fn (): array => [])->url('/x'))->toThrow(InvalidArgumentException::class, 'cannot also navigate with url()')
        ->and(fn (): Action => Action::make('A')->schema(fn (): array => [])->requiresConfirmation())->toThrow(InvalidArgumentException::class, 'not both');
});

it('hands the closure v5\'s $schema, $form and $infolist, and takes the schema back as v5\'s getSchema() does', function (): void {
    $returned = Action::make('Draft')->action('/drafts')->schema(fn (Form $schema): Form => $schema->components([TextInput::make('title')]))->toNode();
    $listed = Action::make('Draft')->action('/drafts')->schema(fn (Form $form, Form $infolist): array => [TextInput::make($form === $infolist ? 'same' : 'apart')])->toNode();

    expect($returned['children'][0]['props']['name'] ?? null)->toBe('title')
        ->and($listed['children'][0]['props']['name'] ?? null)->toBe('same');
});

it('opens no modal when the closure returns no components or null, as v5\'s getSchema() answers null and shouldOpenModal() then finds no schema', function (): void {
    $plain = Action::make('Ping')->action('/ping')->toNode();

    expect(Action::make('Ping')->action('/ping')->schema(fn (): array => [])->toNode())->toBe($plain)
        ->and(Action::make('Ping')->action('/ping')->schema(fn (): ?array => null)->toNode())->toBe($plain)
        ->and(Action::make('Ping')->action('/ping')->schema(fn (): array => [])->opensFormModal())->toBeFalse();
});
