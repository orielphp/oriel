<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;

/*
 * ADR-0114: a nested action's mountUsing() runs on a mount pass sent before its modal opens, the
 * one place on the scope path a parent's getValidatedData() is offered. A failure declines the open.
 */

final class MuProjectModel extends Model {}

final class MuSpy
{
    /** @var list<mixed> */
    public static array $mounted = [];

    public static int $ownerDefaults = 0;
}

function muAssignAction(): Action
{
    return Action::make('Assign owner')
        ->key('assign-owner')
        ->action('/mu/assign')
        ->mountUsing(function (MountedAction $parentAction): void {
            MuSpy::$mounted[] = $parentAction->getValidatedData();
        })
        ->schema([
            TextInput::make('owner')->default(function (?MountedAction $parentAction): ?string {
                MuSpy::$ownerDefaults++;

                return $parentAction === null ? null : 'Owner of '.$parentAction->getRawData()['title'];
            }),
        ]);
}

function muInvoiceAction(Action ...$nested): Action
{
    return Action::make('Create invoice')
        ->key('create-invoice')
        ->action('/mu/invoices')
        ->schema([TextInput::make('title')->required(), TextInput::make('amount')->numeric()])
        ->extraModalFooterActions($nested);
}

class MuPage extends Page
{
    protected function content(): array
    {
        return [
            muInvoiceAction(
                muAssignAction(),
                Action::make('Self judge')->key('self-judge')->action('/mu/self')->mountUsing(function (array $mountedActions): void {
                    end($mountedActions)->getValidatedData();
                })->schema([TextInput::make('x')]),
                Action::make('Writer')->key('writer')->action('/mu/writer')->mountUsing(function (MountedAction $parentAction): void {
                    $parentAction->fillData(['title' => 'Forged']);
                })->schema([TextInput::make('x')]),
                Action::make('Own rules')->key('own-rules')->action('/mu/own')->mountUsing(function (): void {
                    throw ValidationException::withMessages(['elsewhere' => ['Not today.', 'Nor tomorrow.']]);
                })->schema([TextInput::make('x')]),
                Action::make('Bare failure')->key('bare-failure')->action('/mu/bare')->mountUsing(function (): void {
                    throw ValidationException::withMessages([]);
                })->schema([TextInput::make('x')]),
                Action::make('Hidden')->key('hidden-mount')->action('/mu/hidden')->visible(false)->mountUsing(function (): void {
                    MuSpy::$mounted[] = 'hidden';
                })->schema([TextInput::make('x')]),
                Action::make('No reader')->key('no-reader')->action('/mu/none')->mountUsing(function (?MountedAction $parentAction, array $mountedActions): void {
                    MuSpy::$mounted[] = [$parentAction?->getKey(), count($mountedActions)];
                })->schema([TextInput::make('x')->live()]),
            ),
        ];
    }
}

class MuDeepPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Project')->key('project')->action('/mu/project')->schema([TextInput::make('name')->required()])->extraModalFooterActions([
                Action::make('Milestone')->key('milestone')->action('/mu/milestone')->schema([TextInput::make('due')->required()])->extraModalFooterActions([
                    Action::make('Task')->key('task')->action('/mu/task')->mountUsing(function (array $mountedActions, MountedAction $parentAction): void {
                        MuSpy::$mounted[] = $parentAction->getKey();
                        $mountedActions[0]->getValidatedData();
                        $mountedActions[1]->getValidatedData();
                    })->schema([TextInput::make('label')->visible(fn (Get $get): bool => $get('label') !== 'x')]),
                ]),
            ]),
        ];
    }
}

class MuRootPage extends Page
{
    protected function content(): array
    {
        return [Action::make('Root')->key('root-mount')->action('/mu/root')->mountUsing(fn (): null => null)->schema([TextInput::make('x')])];
    }
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function muScope(mixed $test, string $uri, array $payload): ?array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

/**
 * @param  array<string, mixed>  $parentState
 * @return array<string, mixed>
 */
function muMountPass(string $action, array $parentState, bool $mounting = true): array
{
    return [
        'state' => ['owner' => ''],
        'updated' => null,
        'action' => $action,
        'parents' => [['key' => 'create-invoice', 'state' => $parentState]],
        Page::REACTIVE_OPENING_KEY => ['owner'],
        ...($mounting ? [Page::REACTIVE_MOUNTING_KEY => true] : []),
    ];
}

/**
 * @param  array<mixed>  $tree
 * @return array<string, mixed>|null
 */
function muFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = muFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

beforeEach(function (): void {
    MuSpy::$mounted = [];
    MuSpy::$ownerDefaults = 0;
    Page::route('mu', MuPage::class);
    Page::route('mu-deep', MuDeepPage::class);
    Page::route('mu-root', MuRootPage::class);
});

it('tells the renderer a nested action opens only after its page mounts it, and runs nothing at first paint', function (): void {
    $envelope = $this->get('/mu', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $assign = muFind($envelope, 'assign-owner');

    expect($assign['props']['opensAfterMount'])->toBeTrue()
        ->and($assign['props']['reactive'])->toEndWith('/mu/'.Page::REACTIVE_SEGMENT)
        ->and($assign['props']['readsParent'])->toBeTrue()
        ->and(muFind($envelope, 'create-invoice')['props'])->not->toHaveKey('opensAfterMount')
        ->and(MuSpy::$mounted)->toBe([]);
});

it('hands mountUsing() the parent\'s validated data and opens on the modal drawn from the parent', function (): void {
    $scope = muScope($this, '/mu', muMountPass('assign-owner', ['title' => 'March', 'amount' => '12', 'smuggled' => 'x']));

    expect(MuSpy::$mounted)->toBe([['title' => 'March', 'amount' => 12.0]])
        ->and($scope['props'])->not->toHaveKey('mountErrors')
        ->and($scope['children'][0]['props']['default'])->toBe('Owner of March')
        ->and($scope['props']['reactiveWrites'])->toBe(['owner']);
});

it('declines the open with the parent\'s errors under its place in the chain, and draws no field', function (): void {
    $scope = muScope($this, '/mu', muMountPass('assign-owner', ['title' => '', 'amount' => 'lots']));

    expect($scope)->toBe([
        'type' => 'action',
        'key' => 'assign-owner',
        'props' => ['mountErrors' => [
            '_oriel_parents.0.title' => 'The title field is required.',
            '_oriel_parents.0.amount' => 'The amount field must be a number.',
            '_oriel_parents' => __('oriel::actions.parent_needs_attention'),
        ]],
    ])->and(MuSpy::$ownerDefaults)->toBe(0);
});

it('runs mountUsing() only on a mount pass, never on a pass the open modal sends', function (): void {
    $scope = muScope($this, '/mu', muMountPass('assign-owner', ['title' => ''], mounting: false));

    expect(MuSpy::$mounted)->toBe([])
        ->and($scope['props'])->not->toHaveKey('mountErrors')
        ->and($scope['children'][0]['props']['default'])->toBe('Owner of ');
});

it('takes only a literal true as a mount pass', function (mixed $flag): void {
    $payload = [...muMountPass('assign-owner', ['title' => '']), Page::REACTIVE_MOUNTING_KEY => $flag];
    $scope = muScope($this, '/mu', $payload);

    expect(MuSpy::$mounted)->toBe([])
        ->and($scope['props'])->not->toHaveKey('mountErrors');
})->with([['1'], [1], ['true'], [[true]]]);

it('keys each parent by its place in the chain, nearest first, as the request path does', function (): void {
    $scope = muScope($this, '/mu-deep', [
        'state' => ['label' => ''],
        'updated' => null,
        'action' => 'task',
        'parents' => [['key' => 'milestone', 'state' => ['due' => '']], ['key' => 'project', 'state' => ['name' => '']]],
        Page::REACTIVE_OPENING_KEY => ['label'],
        Page::REACTIVE_MOUNTING_KEY => true,
    ]);

    expect(array_keys($scope['props']['mountErrors']))->toBe(['_oriel_parents.1.name', '_oriel_parents'])
        // Review round one: $parentAction is the nearest parent, not the root.
        ->and(MuSpy::$mounted)->toBe(['milestone']);

    $scope = muScope($this, '/mu-deep', [
        'state' => ['label' => ''],
        'updated' => null,
        'action' => 'task',
        'parents' => [['key' => 'milestone', 'state' => ['due' => '']], ['key' => 'project', 'state' => ['name' => 'Apollo']]],
        Page::REACTIVE_OPENING_KEY => ['label'],
        Page::REACTIVE_MOUNTING_KEY => true,
    ]);

    expect(array_keys($scope['props']['mountErrors']))->toBe(['_oriel_parents.0.due', '_oriel_parents']);
});

it('keeps validating the action\'s own form for its submit, refusing it at mount by name', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => muScope($this, '/mu', muMountPass('self-judge', ['title' => 'March'])))
        ->toThrow(LogicException::class, 'getValidatedData() is not offered');
});

it('refuses fillData() outside the nested action\'s handler by name', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => muScope($this, '/mu', muMountPass('writer', ['title' => 'March'])))
        ->toThrow(LogicException::class, 'fillData() writes back only from the nested action\'s handler');
});

it('declines on any validation failure, carrying each message under the key it was thrown with', function (): void {
    $scope = muScope($this, '/mu', muMountPass('own-rules', ['title' => 'March']));

    expect($scope['props']['mountErrors'])->toBe(['elsewhere' => 'Not today.']);
});

it('declines on a failure that carries no message, rather than opening', function (): void {
    $scope = muScope($this, '/mu', muMountPass('bare-failure', ['title' => 'March']));

    expect($scope['props']['mountErrors'])->toBe(['_oriel_parents' => __('oriel::actions.parent_needs_attention')]);
});

it('runs no mountUsing() for an action the reader cannot see', function (): void {
    expect(muScope($this, '/mu', muMountPass('hidden-mount', ['title' => 'March'])))->toBeNull()
        ->and(MuSpy::$mounted)->toBe([]);
});

it('mounts an action that reads no parent with none, and a live one still answers its passes', function (): void {
    muScope($this, '/mu', muMountPass('no-reader', ['title' => 'March']));
    $pass = muScope($this, '/mu', ['state' => ['x' => 'a'], 'updated' => 'x', 'action' => 'no-reader']);

    expect(MuSpy::$mounted)->toBe([['create-invoice', 2]])
        ->and($pass['key'])->toBe('no-reader');
});

it('refuses mountUsing() where no mount pass can run it, by name', function (Closure $build, string $message): void {
    expect(fn () => $build()->toNode())->toThrow(LogicException::class, $message);
})->with([
    // ADR-0114 amendment: a confirmation or content modal mounts too; only an action with no modal cannot.
    'no modal' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (): null => null), 'opens no modal'],
    'beside prefill()' => [fn () => Action::make('A')->key('a')->action('/a')->prefill(['x' => 'y'])->mountUsing(fn (): null => null)->schema([TextInput::make('x')]), 'one replaces the other'],
    'asking for $schema' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn ($schema): null => null)->schema([TextInput::make('x')]), 'does not own the fill'],
    'asking for a Form by type' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Form $f): null => null)->schema([TextInput::make('x')]), 'does not own the fill'],
    'asking for $set' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn ($set): null => null)->schema([TextInput::make('x')]), 'writes and reads no form state'],
    'asking for a Set by type' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Set $write): null => null)->schema([TextInput::make('x')]), 'writes and reads no form state'],
    'asking for a Get by type' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Get $read): null => null)->schema([TextInput::make('x')]), 'writes and reads no form state'],
    'asking for $state' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn ($state): null => null)->schema([TextInput::make('x')]), 'writes and reads no form state'],
    'asking for a union of Set and Get' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Set|Get $w): null => null)->schema([TextInput::make('x')]), 'writes and reads no form state'],
    'asking for $data' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (array $data): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    'asking for $arguments' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn ($arguments): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    'asking for $livewire' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn ($livewire): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    'asking for an intersection type' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Form&Countable $w): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    'a Model under another name' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (?Model $subject): null => null)->schema([TextInput::make('x')]), 'goes by the name $record'],
    'an abstract class the container cannot build' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Component $other, ?Countable $thing): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    // Round four: a concrete model the container could build, so only the name check refuses it.
    'a concrete Model under another name' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (?MuProjectModel $project): null => null)->schema([TextInput::make('x')]), 'goes by the name $record'],
    'a record that cannot be null outside a row' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (Model $record): null => null)->schema([TextInput::make('x')]), 'outside a table row there may be none'],
    'a variadic' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (...$rest): null => null)->schema([TextInput::make('x')]), 'which a mount cannot supply'],
    'no page to answer it' => [fn () => Action::make('A')->key('a')->action('/a')->mountUsing(fn (): null => null)->schema([TextInput::make('x')]), 'only a modal its page draws'],
]);

it('takes what a mount can supply, by name or by type, the positive control for the refusals', function (): void {
    $action = Action::make('A')->key('a')->action('/a')
        ->mountUsing(fn (?MountedAction $parentAction, array $mountedActions, ?Model $record, Action $action, Component $component, ?string $model, ?string $operation, ?MountedAction $nearest = null): null => null)
        ->schema([TextInput::make('x')])
        ->reactive('/_oriel/reactive');

    expect($action->toNode()['props']['opensAfterMount'])->toBeTrue();
});

// Review round three, R3: what the evaluator already resolves stays legal: a default, a nullable
// builtin, a class the container builds.
it('takes a default, a nullable value and a service the container builds', function (): void {
    $action = Action::make('A')->key('a')->action('/a')
        ->mountUsing(fn (Request $request, ?string $note, $flag = null): null => null)
        ->schema([TextInput::make('x')])
        ->reactive('/_oriel/reactive');

    expect($action->toNode()['props']['opensAfterMount'])->toBeTrue();
});

it('refuses mountUsing() on a root action, whose mount is its prefill()', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/mu-root', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))
        ->toThrow(LogicException::class, 'is not drawn inside another action\'s modal');
});
