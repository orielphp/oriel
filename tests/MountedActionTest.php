<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;

/*
 * ADR-0113's request path: a nested action's handler reads a parent's state through the parent it
 * names itself, so the posted chain supplies state and never a schema.
 */

function invoiceAction(): Action
{
    return Action::make('Create invoice')
        ->key('create-invoice')
        ->action('/invoices')
        ->schema([
            TextInput::make('title')->required(),
            TextInput::make('reference')->required(),
            TextInput::make('amount')->numeric(),
            TextInput::make('team.name'),
            TextInput::make('internal')->dehydrated(false),
        ]);
}

function projectAction(): Action
{
    return Action::make('Edit project')->key('edit-project')->action('/projects')->schema([TextInput::make('name')->required()]);
}

/** @param list<mixed> $chain */
function nestedRequest(array $chain, array $own = []): Request
{
    return Request::create('/invoices/reference', 'POST', [...$own, MountedAction::REQUEST_KEY => $chain]);
}

it('hands the handler the parent the request carries state for, and null for one it does not', function (): void {
    $request = nestedRequest([['key' => 'create-invoice', 'state' => ['title' => 'March']]]);

    expect(MountedAction::fromRequest($request, invoiceAction()))->toBeInstanceOf(MountedAction::class)
        ->and(MountedAction::fromRequest($request, projectAction()))->toBeNull()
        ->and(MountedAction::fromRequest(Request::create('/x', 'POST'), invoiceAction()))->toBeNull();
});

it('refuses to name a parent with no key, which no request can address', function (): void {
    $unkeyed = Action::make()->label(fn (): string => 'Create invoice')->action('/invoices')->schema([TextInput::make('title')]);

    expect(fn () => MountedAction::fromRequest(nestedRequest([]), $unkeyed))
        ->toThrow(LogicException::class, 'has no key()');
});

it('cuts the raw state to the fields the declared parent names', function (): void {
    $parent = MountedAction::fromRequest(nestedRequest([[
        'key' => 'create-invoice',
        'state' => ['title' => 'March', 'team' => ['name' => 'Ops', 'secret' => 'x'], 'smuggled' => 'y', 'internal' => 'z'],
    ]]), invoiceAction());

    expect($parent->getRawData())->toBe(['title' => 'March', 'team' => ['name' => 'Ops'], 'internal' => 'z'])
        ->and($parent->getKey())->toBe('create-invoice');
});

it('passes a hidden, disabled or non dehydrated field and a repeater\'s whole subtree as posted, which the docs state', function (): void {
    $parentAction = Action::make('Edit')->key('edit')->action('/edit')->schema([
        TextInput::make('shown'),
        TextInput::make('hidden')->hidden(),
        TextInput::make('locked')->disabled(),
        Repeater::make('rows')->schema([TextInput::make('name')]),
    ]);

    $parent = MountedAction::fromRequest(nestedRequest([[
        'key' => 'edit',
        'state' => ['shown' => 'a', 'hidden' => 'b', 'locked' => 'c', 'rows' => [['name' => 'x', 'smuggled' => 'y']], 'undeclared' => 'z'],
    ]]), $parentAction);

    expect($parent->getRawData())->toBe(['shown' => 'a', 'hidden' => 'b', 'locked' => 'c', 'rows' => [['name' => 'x', 'smuggled' => 'y']]]);
});

it('validates the parent state with the parent schema\'s rules and casts its numbers', function (): void {
    $parent = MountedAction::fromRequest(nestedRequest([[
        'key' => 'create-invoice',
        'state' => ['title' => 'March', 'reference' => 'INV-1', 'amount' => '12', 'internal' => 'z', 'smuggled' => 'y'],
    ]]), invoiceAction());

    $validated = $parent->getValidatedData();

    expect($validated)->toMatchArray(['title' => 'March', 'reference' => 'INV-1'])
        ->not->toHaveKeys(['internal', 'smuggled'])
        ->and($validated['amount'])->toBe(12.0);
});

it('reports an invalid parent under its place in the chain, with one message for the nested form', function (): void {
    $request = nestedRequest([
        ['key' => 'edit-project', 'state' => ['name' => 'Apollo']],
        ['key' => 'create-invoice', 'state' => ['title' => '', 'reference' => 'INV-1']],
    ]);

    try {
        MountedAction::fromRequest($request, invoiceAction())->getValidatedData();

        $this->fail('An invalid parent validated.');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe([MountedAction::REQUEST_KEY.'.1.title', MountedAction::REQUEST_KEY])
            ->and($exception->errors()[MountedAction::REQUEST_KEY])->toBe([__('oriel::actions.parent_needs_attention')]);
    }

    // The positive control: the valid ancestor in the same chain validates.
    expect(MountedAction::fromRequest($request, projectAction())->getValidatedData())->toBe(['name' => 'Apollo']);
});

it('reaches any action in the chain it names, the whole open chain', function (): void {
    $request = nestedRequest([
        ['key' => 'create-invoice', 'state' => ['title' => 'March']],
        ['key' => 'edit-project', 'state' => ['name' => 'Apollo']],
    ]);

    expect(MountedAction::fromRequest($request, projectAction())->getRawData())->toBe(['name' => 'Apollo'])
        ->and(MountedAction::fromRequest($request, invoiceAction())->getRawData())->toBe(['title' => 'March']);
});

it('refuses a chain that names one action twice, or carries a state that is not a map', function (array $chain): void {
    expect(fn () => MountedAction::fromRequest(nestedRequest($chain), invoiceAction()))
        ->toThrow(ValidationException::class);
})->with([
    'a key twice' => [[['key' => 'create-invoice', 'state' => []], ['key' => 'create-invoice', 'state' => []]]],
    'a scalar state' => [[['key' => 'create-invoice', 'state' => 'title=March']]],
    'a chain that is not a list' => [['create-invoice' => ['state' => []]]],
]);

it('fills the parent\'s open modal through an effect, only with the fields it names', function (): void {
    MountedAction::fromRequest(nestedRequest([['key' => 'create-invoice', 'state' => []]]), invoiceAction())
        ->fillData(['reference' => 'INV-42', 'team' => ['name' => 'Ops'], 'smuggled' => 'y']);

    $effect = Effect::flashed()[0];

    expect($effect['type'])->toBe('fill-modal')
        ->and($effect['target'])->toBe('create-invoice')
        ->and($effect['values'])->toBe(['reference' => 'INV-42', 'team.name' => 'Ops']);
});
