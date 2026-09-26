<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;

// v5's six other closure utilities (Component.php:82-95), beside $get, $set, $operation and $record.

class CuProject extends Model
{
    protected $guarded = [];
}

/** @return array<string, mixed>|null the first node whose `name` prop matches */
function cuNode(array $tree, string $name): ?array
{
    if (($tree['props']['name'] ?? null) === $name) {
        return $tree;
    }

    foreach ([...($tree['children'] ?? []), ...array_merge([], ...array_values($tree['slots'] ?? []))] as $child) {
        if (($found = cuNode($child, $name)) !== null) {
            return $found;
        }
    }

    return null;
}

function cuHelper(Form $form, string $name): mixed
{
    return cuNode($form->toNode(), $name)['props']['helperText'] ?? null;
}

it('hands a field closure the six utilities v5 injects', function (): void {
    $form = Form::make('/p')->operation(Operation::Edit)->record(new CuProject(['name' => 'Ada']))->schema([
        TextInput::make('name')->helperText(fn ($state, $rawState, $model, $context, $component, $parentRepeaterItemIndex): string => json_encode([$state, $rawState, $model, $context, $component::class, $parentRepeaterItemIndex], JSON_THROW_ON_ERROR)),
    ])->fill(['name' => 'Ada']);

    expect(json_decode((string) cuHelper($form, 'name'), true))->toBe(['Ada', 'Ada', CuProject::class, 'edit', TextInput::class, 0]);
});

it('resolves $component by name and by the component own type, as v5 does', function (): void {
    $seen = [];
    $field = TextInput::make('name')
        ->helperText(function (TextInput $input, $component) use (&$seen): string {
            $seen = [$input, $component];

            return 'ok';
        });

    Form::make('/p')->schema([$field])->toNode();

    expect($seen[0])->toBe($field)->and($seen[1])->toBe($field);
});

it('gives $context the operation string, and null on a form with none', function (): void {
    $edit = Form::make('/p')->operation(Operation::Edit)->schema([TextInput::make('a')->helperText(fn (?string $context): string => $context ?? 'none')]);
    $plain = Form::make('/p')->schema([TextInput::make('a')->helperText(fn (?string $context): string => $context ?? 'none')]);

    expect(cuHelper($edit, 'a'))->toBe('edit')->and(cuHelper($plain, 'a'))->toBe('none');
});

it('gives $model the record class, the form model class without a record, and null with neither', function (): void {
    $closure = fn (?string $model): string => $model ?? 'none';

    $edit = Form::make('/p')->record(new CuProject)->schema([TextInput::make('a')->helperText($closure)]);
    $create = Form::make('/p')->operation(Operation::Create)->schema([TextInput::make('a')->helperText($closure)])->model(CuProject::class);
    $plain = Form::make('/p')->schema([TextInput::make('a')->helperText($closure)]);

    expect(cuHelper($edit, 'a'))->toBe(CuProject::class)
        ->and(cuHelper($create, 'a'))->toBe(CuProject::class)
        ->and(cuHelper($plain, 'a'))->toBe('none');
});

it('gives $state the cast value and $rawState the posted one on a re-evaluation', function (): void {
    $form = Form::make('/p')->reactive('/p/_oriel/reactive')->schema([
        TextInput::make('qty')->numeric()->live()->helperText(fn ($state, $rawState): string => var_export([$state, $rawState], true)),
    ])->state(FormState::make(['qty' => '1e2'], 'qty'));

    expect(cuHelper($form, 'qty'))->toBe(var_export([100.0, '1e2'], true));
});

it('gives $state the value a plain form renders with, its fill or its default', function (): void {
    $form = Form::make('/p')->schema([
        TextInput::make('a')->default('draft')->helperText(fn (?string $state): string => $state ?? 'none'),
        TextInput::make('b')->helperText(fn (?string $state): string => $state ?? 'none'),
    ]);

    expect(cuHelper($form, 'a'))->toBe('draft')->and(cuHelper($form, 'b'))->toBe('none');
});

it('gives $parentRepeaterItemIndex each row its own position, and 0 outside a repeater', function (): void {
    $form = Form::make('/p')->reactive('/p/_oriel/reactive')->schema([
        TextInput::make('title')->helperText(fn (int $parentRepeaterItemIndex): string => "at {$parentRepeaterItemIndex}"),
        Repeater::make('lines')->schema([
            TextInput::make('rate')->helperText(fn (int $parentRepeaterItemIndex): string => "row {$parentRepeaterItemIndex}"),
        ]),
    ])->fill(['lines' => [['rate' => 1], ['rate' => 2], ['rate' => 3]]]);

    $node = $form->toNode();

    expect(cuNode($node, 'title')['props']['helperText'])->toBe('at 0')
        ->and(cuNode($node, 'lines.0.rate')['props']['helperText'])->toBe('row 0')
        ->and(cuNode($node, 'lines.2.rate')['props']['helperText'])->toBe('row 2');
});

it('gives a layout component the state of the container it sits in', function (): void {
    $form = Form::make('/p')->reactive('/p/_oriel/reactive')->schema([
        TextInput::make('name')->live(),
        Section::make('Summary')->schema([
            Text::make()->content(fn (array $state): string => 'name is '.($state['name'] ?? '?')),
        ]),
    ])->state(FormState::make(['name' => 'Ada'], 'name'));

    expect(json_encode($form->toNode(), JSON_THROW_ON_ERROR))->toContain('name is Ada');
});

it('gives an entry its own value as $state', function (): void {
    $list = Infolist::make()->record(new CuProject(['name' => 'Ada']))->schema([
        TextEntry::make('name')->visible(fn ($state, $rawState): bool => $state === 'Ada' && $rawState === 'Ada'),
        TextEntry::make('email')->visible(fn ($state): bool => $state === 'Ada'),
    ]);

    $labels = array_column(array_column($list->toNode()['children'], 'props'), 'label');

    expect($labels)->toBe(['Name']);
});

it('lets a caller value win over the bag, as a hook own $state does', function (): void {
    $seen = null;
    $form = Form::make('/p')->reactive('/p/_oriel/reactive')->schema([
        TextInput::make('qty')->numeric()->live()->afterStateUpdated(function ($state) use (&$seen): void {
            $seen = $state;
        }),
    ])->state(FormState::make(['qty' => '7'], 'qty'));

    $form->toNode();

    expect($seen)->toBe('7');
});

it('gives a layout component inside a relation container that container\'s state', function (): void {
    $form = Form::make('/p')->reactive('/p/_oriel/reactive')->schema([
        TextInput::make('name')->live(),
        Section::make('Team')->relationship('team')->schema([
            TextInput::make('name')->live(),
            Text::make()->content(fn (array $state): string => 'team is '.($state['name'] ?? '?')),
        ]),
    ])->state(FormState::make(['name' => 'Ada', 'team.name' => 'Platform'], 'team.name'));

    expect(json_encode($form->toNode(), JSON_THROW_ON_ERROR))->toContain('team is Platform');
});

it('gives an action\'s closures its record\'s class as $model', function (): void {
    $action = Action::make('Archive')->url('/archive')->record(new CuProject)->label(fn (?string $model): string => $model ?? 'none');

    expect($action->toNode()['props']['label'])->toBe(CuProject::class);
});
