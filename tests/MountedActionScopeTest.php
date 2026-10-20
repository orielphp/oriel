<?php

declare(strict_types=1);

use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Utilities\Get;

/*
 * ADR-0113's scope path: a nested modal's re-evaluation carries the chain, and the page resolves
 * the parents from its own walk, so the client supplies state and nothing else.
 */

function masReferenceAction(): Action
{
    return Action::make('Generate reference')
        ->key('generate-reference')
        ->action('/mas/reference')
        ->schema([
            TextInput::make('prefix')->default(fn (?MountedAction $parentAction): ?string => ($title = $parentAction?->getRawData()['title'] ?? null) === null ? null : strtoupper(substr((string) $title, 0, 3))),
            TextInput::make('chain')->default(fn (array $mountedActions): string => implode('>', array_map(fn (MountedAction $mounted): string => $mounted->getKey(), $mountedActions))),
        ]);
}

function masInvoiceAction(Action ...$nested): Action
{
    return Action::make('Create invoice')
        ->key('create-invoice')
        ->action('/mas/invoices')
        ->schema([TextInput::make('title')->required(), TextInput::make('reference')])
        ->extraModalFooterActions($nested);
}

class MasPage extends Page
{
    protected function content(): array
    {
        return [
            masInvoiceAction(
                masReferenceAction(),
                // A nested modal that reacts but never reads its parent: the positive control for
                // the flag.
                Action::make('Labelled reference')->key('labelled-reference')->action('/mas/labelled')->schema([
                    TextInput::make('label')->default(fn (?MountedAction $parentAction): string => $parentAction?->getRawData()['title'] ?? 'NONE'),
                ]),
                Action::make('Plain')->key('plain')->action('/mas/plain')->schema([TextInput::make('note')->visible(fn (Get $get): bool => $get('note') !== 'hide')]),
            ),
            Action::make('Elsewhere')->key('elsewhere')->action('/mas/elsewhere')->schema([TextInput::make('title')]),
            Action::make('Root reader')->key('elsewhere-reader')->action('/mas/root')->schema([
                TextInput::make('prefix')->default(fn (?MountedAction $parentAction): string => $parentAction === null ? 'ROOT' : 'NESTED'),
                TextInput::make('chain')->default(fn (array $mountedActions): string => implode('>', array_map(fn (MountedAction $mounted): string => $mounted->getKey(), $mountedActions))),
            ]),
        ];
    }
}

class MasUnkeyedParentPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make()->label(fn (): string => 'Loose')->action('/mas/loose')->schema([TextInput::make('title')])->extraModalFooterActions([masReferenceAction()]),
        ];
    }
}

class MasReviewPage extends Page
{
    /** @var array<string, int> */
    public static array $parentSchemaBuilds = [];

    protected function content(): array
    {
        return [
            // F1: a nested live modal that reads no parent, under a parent with no key.
            Action::make('Loose')->action('/mas/loose')->schema([TextInput::make('title')])->extraModalFooterActions([
                Action::make('Plain')->key('zz-plain')->action('/mas/plain')->schema([TextInput::make('note')->visible(fn (Get $get): bool => $get('note') !== 'hide')]),
            ]),
            // N1: the only closure reading the parent sits inside a repeater item.
            Action::make('Rows parent')->key('rows-parent')->action('/mas/rows')->schema([TextInput::make('title')])->extraModalFooterActions([
                Action::make('Rows child')->key('rows-child')->action('/mas/rows-child')->schema([
                    TextInput::make('note')->live(),
                    Repeater::make('lines')->schema([
                        TextInput::make('line')->placeholder(fn (?MountedAction $parentAction): string => 'ROW:'.($parentAction?->getRawData()['title'] ?? 'NONE')),
                    ]),
                ]),
            ]),
            // Round three: a toggle the renderer seeds false for its null default.
            Action::make('Toggle parent')->key('toggle-parent')->action('/mas/tp')->schema([TextInput::make('title')])->extraModalFooterActions([
                Action::make('Toggle child')->key('toggle-child')->action('/mas/tc')->schema([
                    Toggle::make('urgent')->default(fn (?MountedAction $parentAction): ?bool => $parentAction === null ? null : ($parentAction->getRawData()['title'] ?? '') === 'Urgent'),
                    TextInput::make('note')->live(),
                ]),
            ]),
            Action::make('Counted')
                ->key('counted')
                ->action('/mas/counted')
                ->schema([TextInput::make('title')->visible(function (): bool {
                    self::$parentSchemaBuilds['title'] = (self::$parentSchemaBuilds['title'] ?? 0) + 1;

                    return true;
                })])
                ->extraModalFooterActions([
                    Action::make('Typed')->key('typed')->action('/mas/typed')->schema([
                        // F6: typed rather than named.
                        TextInput::make('typed')->default(fn (?MountedAction $parent): string => $parent === null ? 'NONE' : 'HAS'),
                        // F8: several reads of the parent in one pass.
                        TextInput::make('reads')->default(fn (?MountedAction $parentAction): string => implode('', array_map(fn (): string => (string) ($parentAction?->getRawData()['title'] ?? ''), range(1, 5)))),
                    ]),
                ]),
        ];
    }
}

class MasValidatingPage extends Page
{
    protected function content(): array
    {
        return [
            masInvoiceAction(
                Action::make('Judge')->key('judge')->action('/mas/judge')->schema([
                    TextInput::make('verdict')->default(fn (?MountedAction $parentAction): ?string => $parentAction === null ? null : json_encode($parentAction->getValidatedData())),
                ]),
            ),
        ];
    }
}

/**
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>|null
 */
function masScope(mixed $test, string $uri, array $payload): ?array
{
    return $test->post($uri.'/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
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
function masFind(array $tree, string $key): ?array
{
    if (($tree['key'] ?? null) === $key) {
        return $tree;
    }

    foreach ($tree as $value) {
        if (is_array($value) && ($found = masFind($value, $key)) !== null) {
            return $found;
        }
    }

    return null;
}

/** @param array<string, mixed> $node */
function masDefault(array $node, string $name): mixed
{
    foreach ($node['children'] ?? [] as $child) {
        if (($child['props']['name'] ?? null) === $name) {
            return $child['props']['default'] ?? null;
        }
    }

    return null;
}

beforeEach(function (): void {
    Page::route('mas', MasPage::class);
    Page::route('mas-unkeyed', MasUnkeyedParentPage::class);
    Page::route('mas-validating', MasValidatingPage::class);
    Page::route('mas-review', MasReviewPage::class);
});

it('wires a nested modal that reads its parent and says so, and a reacting one that does not stays unflagged', function (): void {
    $envelope = $this->get('/mas', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');

    $reference = masFind($envelope, 'generate-reference');
    $plain = masFind($envelope, 'plain');

    expect($reference['props']['reactive'])->toEndWith('/mas/'.Page::REACTIVE_SEGMENT)
        ->and($reference['props']['readsParent'])->toBeTrue()
        ->and($plain['props']['reactive'])->toEndWith('/mas/'.Page::REACTIVE_SEGMENT)
        ->and($plain['props'])->not->toHaveKey('readsParent');
});

it('draws the nested modal first with no parent, as the page paints it before any modal is open', function (): void {
    $reference = masFind($this->get('/mas', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->json('props.envelope'), 'generate-reference');

    expect(masDefault($reference, 'prefix'))->toBeNull()
        ->and(masDefault($reference, 'chain'))->toBeNull();
});

it('hands the nested modal its parent\'s posted state, the parent resolved from the page\'s own walk', function (): void {
    $scope = masScope($this, '/mas', [
        'state' => [],
        'updated' => null,
        'action' => 'generate-reference',
        'parents' => [['key' => 'create-invoice', 'state' => ['title' => 'March', 'smuggled' => 'x']]],
    ]);

    expect(masDefault($scope, 'prefix'))->toBe('MAR')
        ->and(masDefault($scope, 'chain'))->toBe('create-invoice>generate-reference');
});

it('ignores posted state for an action that does not enclose the nested modal', function (): void {
    $scope = masScope($this, '/mas', [
        'state' => [],
        'updated' => null,
        'action' => 'generate-reference',
        'parents' => [['key' => 'elsewhere', 'state' => ['title' => 'Forged']]],
    ]);

    expect(masDefault($scope, 'prefix'))->toBeNull()
        ->and(masDefault($scope, 'chain'))->toBe('create-invoice>generate-reference');
});

it('answers nothing for a chain it cannot read', function (): void {
    expect(masScope($this, '/mas', ['state' => [], 'updated' => null, 'action' => 'generate-reference', 'parents' => 'create-invoice']))->toBeNull()
        ->and(masScope($this, '/mas', ['state' => [], 'updated' => null, 'action' => 'generate-reference', 'parents' => []]))->not->toBeNull();
});

it('refuses getValidatedData() inside a nested modal\'s re-evaluation by name', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => masScope($this, '/mas-validating', [
        'state' => [],
        'updated' => null,
        'action' => 'judge',
        'parents' => [['key' => 'create-invoice', 'state' => ['title' => 'March']]],
    ]))->toThrow(LogicException::class, 'getValidatedData() is not offered');
});

it('refuses a nested modal reading a parent that has no key, at build', function (): void {
    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/mas-unkeyed', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))
        ->toThrow(LogicException::class, 'is read as a parent and has no key()');
});

it('hands a root action null and an empty chain, as v5 injects null into a root action', function (): void {
    $scope = masScope($this, '/mas', ['state' => [], 'updated' => null, 'action' => 'elsewhere-reader', 'parents' => []]);

    expect(masDefault($scope, 'prefix'))->toBe('ROOT')
        ->and(masDefault($scope, 'chain'))->toBe('elsewhere-reader');
});

it('re-evaluates a nested modal that reads no parent under a parent with no key', function (): void {
    $scope = masScope($this, '/mas-review', ['state' => ['note' => 'x'], 'updated' => 'note', 'action' => 'zz-plain']);

    expect($scope['key'])->toBe('zz-plain');
});

it('injects the parent to a parameter typed MountedAction under any name, and null at first paint', function (): void {
    $first = masFind($this->get('/mas-review', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope'), 'typed');
    $scope = masScope($this, '/mas-review', ['state' => [], 'updated' => null, 'action' => 'typed', 'parents' => [['key' => 'counted', 'state' => ['title' => 'T']]]]);

    expect(masDefault($first, 'typed'))->toBe('NONE')
        ->and(masDefault($scope, 'typed'))->toBe('HAS');
});

it('builds the parent\'s schema once however often a pass reads it', function (): void {
    MasReviewPage::$parentSchemaBuilds = [];
    masScope($this, '/mas-review', ['state' => [], 'updated' => null, 'action' => 'typed', 'parents' => [['key' => 'counted', 'state' => ['title' => 'T']]]]);
    $once = MasReviewPage::$parentSchemaBuilds['title'] ?? 0;

    expect($once)->toBeGreaterThan(0)->toBeLessThanOrEqual(3);
});

it('reads the parent for a closure inside a repeater item, which is where the parent is handed', function (): void {
    $envelope = $this->get('/mas-review', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1'])->assertOk()->json('props.envelope');
    $scope = masScope($this, '/mas-review', ['state' => ['note' => 'x'], 'updated' => 'note', 'action' => 'rows-child', 'parents' => [['key' => 'rows-parent', 'state' => ['title' => 'March']]]]);

    expect(masFind($envelope, 'rows-child')['props']['readsParent'] ?? false)->toBeTrue()
        ->and(json_encode($scope))->toContain('ROW:March');
});

/*
 * Only the renderer knows which fields still hold what it seeded at first paint (a toggle's null
 * default is seeded false), so it names them under `opening` on every pass until one answers, and
 * the server writes a parent-drawn default into exactly those. A prefilled field is not named.
 */
it('writes a parent-drawn default into every field the renderer names as untouched', function (): void {
    $scope = masScope($this, '/mas-review', [
        'state' => ['urgent' => false, 'note' => null],
        'updated' => null,
        'action' => 'toggle-child',
        Page::REACTIVE_OPENING_KEY => ['urgent', 'note'],
        'parents' => [['key' => 'toggle-parent', 'state' => ['title' => 'Urgent']]],
    ]);

    expect(masDefault($scope, 'urgent'))->toBeTrue()
        ->and($scope['props']['reactiveWrites'])->toBe(['urgent']);
});

it('writes nothing into a field the renderer did not name, whatever it holds', function (): void {
    $scope = masScope($this, '/mas', [
        'state' => ['prefix' => 'INV', 'chain' => ''],
        'updated' => null,
        'action' => 'generate-reference',
        Page::REACTIVE_OPENING_KEY => ['chain'],
        'parents' => [['key' => 'create-invoice', 'state' => ['title' => 'March']]],
    ]);

    expect($scope['props']['reactiveWrites'])->toBe(['chain']);
});

it('answers nothing for a chain naming one parent twice', function (): void {
    expect(masScope($this, '/mas', [
        'state' => [],
        'updated' => null,
        'action' => 'generate-reference',
        'parents' => [['key' => 'create-invoice', 'state' => ['title' => 'A']], ['key' => 'create-invoice', 'state' => ['title' => 'B']]],
    ]))->toBeNull();
});

it('still writes on a named pass that left before the open pass answered', function (): void {
    $scope = masScope($this, '/mas-review', [
        'state' => ['urgent' => false, 'note' => 'typed'],
        'updated' => 'note',
        'action' => 'toggle-child',
        Page::REACTIVE_OPENING_KEY => ['urgent'],
        'parents' => [['key' => 'toggle-parent', 'state' => ['title' => 'Urgent']]],
    ]);

    expect($scope['props']['reactiveWrites'])->toContain('urgent');
});

it('refuses a parent reader the page never hands its parents, by name', function (string $page): void {
    Page::route('mas-refused', $page);

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/mas-refused', ['X-Inertia' => 'true', 'X-Inertia-Version' => '1']))
        ->toThrow(LogicException::class, 'handed its parents only');
})->with([
    'a field in a modal\'s content slot' => [MasContentReaderPage::class],
    'an action inside a modal\'s form' => [MasFormActionReaderPage::class],
]);

class MasContentReaderPage extends Page
{
    protected function content(): array
    {
        return [masInvoiceAction(Action::make('Slot reader')->key('slot-reader')->action('/mas/slot')->schema([TextInput::make('a')])->modalContent([
            TextInput::make('peek')->placeholder(fn (?MountedAction $parentAction): string => 'SLOT:'.($parentAction?->getKey() ?? 'NONE')),
        ]))];
    }
}

class MasFormActionReaderPage extends Page
{
    protected function content(): array
    {
        return [masInvoiceAction(Action::make('Form holder')->key('form-holder')->action('/mas/holder')->schema([
            TextInput::make('code')->afterContent([
                Action::make('In form')->key('in-form')->action('/mas/in-form')->schema([
                    TextInput::make('x')->default(fn (?MountedAction $parentAction): string => $parentAction?->getKey() ?? 'NONE'),
                ]),
            ]),
        ]))];
    }
}
