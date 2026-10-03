<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;

/*
 * ADR-0117: v5's arguments. The page builds an action per instance, so its closures read the
 * arguments it was declared with; its handler reads them off its request, sealed to its key on
 * the wire, so a reader can send only arguments the server issued for that action.
 */

final class AaSpy
{
    /** @var list<mixed> */
    public static array $seen = [];
}

/** @param array<string, mixed> $body */
function aaRequest(array $body): Request
{
    return Request::create('/aa', 'POST', $body);
}

/** @return array<string, mixed> */
function aaProps(Action $action): array
{
    return $action->toNode()['props'] ?? [];
}

function aaSealOf(Action $action): string
{
    $seal = aaProps($action)['arguments'] ?? null;

    return is_string($seal) ? $seal : throw new LogicException('No seal.');
}

function aaDelete(int $post): Action
{
    return Action::make('Delete')->key('delete-post')->action('/aa/delete')->requiresConfirmation()->arguments(['post' => $post]);
}

class AaPage extends Page
{
    protected function content(): array
    {
        return [
            Action::make('Plan')
                ->key('plan')
                ->action('/aa/plan')
                ->arguments(['number' => 1])
                ->schema([TextInput::make('title')])
                ->extraModalFooterActions([
                    Action::make('Second')
                        ->key('second')
                        ->action('/aa/second')
                        ->arguments(['number' => 2])
                        ->schema([
                            TextInput::make('parents')->default(fn (array $mountedActions): string => implode(',', array_map(fn (MountedAction $mounted): string => $mounted->getKey().'='.($mounted->getArguments()['number'] ?? '?'), $mountedActions))),
                        ]),
                    Action::make('Check')
                        ->key('check')
                        ->modalContent([Text::make('Checked.')])
                        ->arguments(['scope' => 'draft'])
                        ->mountUsing(function (array $arguments, ?MountedAction $parentAction): void {
                            AaSpy::$seen[] = [$arguments, $parentAction?->getArguments()];
                        }),
                ]),
        ];
    }
}

/** @return array<string, mixed>|null */
function aaScope(mixed $test, array $payload): ?array
{
    return $test->post('/aa-page/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => $payload], [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Data' => Page::ACTION_SCOPE_PROP,
        'X-Inertia-Partial-Component' => 'OrielPage',
    ])->assertOk()->json('props.'.Page::ACTION_SCOPE_PROP);
}

beforeEach(function (): void {
    AaSpy::$seen = [];
    Page::route('aa-page', AaPage::class);
});

// ---- v5's HasArguments, whole ----

it('keeps v5\'s arguments(), mergeArguments(), getArguments(), resetArguments() and hasArguments()', function (): void {
    $action = Action::make('A');

    expect($action->hasArguments())->toBeFalse()
        ->and($action->getArguments())->toBe([]);

    $action->arguments(['a' => 1, 'b' => 2])->mergeArguments(['b' => 3, 'c' => 4]);

    expect($action->getArguments())->toBe(['a' => 1, 'b' => 3, 'c' => 4])
        ->and($action->hasArguments())->toBeTrue();

    // An empty list still counts as given, as in v5; null unsets.
    expect(Action::make('B')->arguments([])->hasArguments())->toBeTrue()
        ->and($action->arguments(['z' => 1])->getArguments())->toBe(['z' => 1])
        ->and($action->resetArguments()->hasArguments())->toBeFalse()
        ->and($action->getArguments())->toBe([]);
});

it('hands the action\'s own closures its arguments, and an empty map when it was given none', function (): void {
    $props = aaProps(Action::make('A')->key('a')->url('/a')->arguments(['channel' => 'email'])->label(fn (array $arguments): string => 'Notify by '.$arguments['channel']));
    $bare = aaProps(Action::make('B')->key('b')->url('/b')->label(fn (array $arguments): string => 'Got '.count($arguments)));

    expect($props['label'])->toBe('Notify by email')
        ->and($bare['label'])->toBe('Got 0');
});

// ---- The seal ----

it('seals the arguments of an action that posts, and its handler opens them through the action', function (): void {
    $seal = aaSealOf(aaDelete(7));

    expect(aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seal])))->toBe(['post' => 7])
        // Readable, not secret: the page already shows what the values name.
        ->and(json_decode((string) base64_decode(strtr(explode('.', $seal)[0], '-_', '+/')), true))->toBe(['post' => 7]);
});

it('reads no arguments off a request that carries none, as v5 hands an action given none', function (): void {
    expect(aaDelete(0)->argumentsFromRequest(aaRequest([])))->toBe([]);
});

it('opens a seal from any instance on the route in one handler, whatever key each instance carries', function (): void {
    $seven = aaSealOf(Action::make('Delete')->key('delete-post-7')->action('/aa/delete')->arguments(['post' => 7]));
    $eight = aaSealOf(Action::make('Delete')->key('delete-post-8')->action('/aa/delete')->arguments(['post' => 8]));
    $handler = Action::make('Delete')->action('/aa/delete');

    expect($handler->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seven])))->toBe(['post' => 7])
        ->and($handler->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $eight])))->toBe(['post' => 8]);
});

it('refuses to read arguments for an action that makes no POST, by name', function (): void {
    expect(fn () => Action::make('Look')->url('/aa/look')->argumentsFromRequest(aaRequest([])))
        ->toThrow(LogicException::class, 'makes no POST of its own');
});

it('refuses a seal the reader changed or borrowed from another action', function (Closure $forge): void {
    $seal = aaSealOf(aaDelete(7));

    expect(fn () => aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $forge($seal)])))
        ->toThrow(ValidationException::class, 'did not issue for this action');
})->with([
    'another post id' => [fn (string $seal): string => rtrim(strtr(base64_encode('{"post":8}'), '+/', '-_'), '=').'.'.explode('.', $seal)[1]],
    'a changed mac' => [fn (string $seal): string => explode('.', $seal)[0].'.'.rtrim(strtr(base64_encode(str_repeat("\0", 32)), '+/', '-_'), '=')],
    'another route\'s seal' => [fn (string $seal): string => aaSealOf(Action::make('Archive')->key('archive-post')->action('/aa/archive')->arguments(['post' => 7]))],
    'the same url under another method' => [fn (string $seal): string => aaSealOf(Action::make('Delete')->key('delete-post')->action('/aa/delete')->method('delete')->arguments(['post' => 7]))],
    'a mac keyed by the raw application key' => [function (string $seal): string {
        $body = explode('.', $seal)[0];
        $mac = hash_hmac('sha256', 'post /aa/delete'."\0".$body, app('encrypter')->getKey(), true);

        return $body.'.'.rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }],
    'not a seal' => [fn (string $seal): string => 'post=7'],
    'an array' => [fn (string $seal): array => ['post' => 7]],
]);

it('opens a key past 2^53 as the exact int it sealed, and refuses the seal forged to its rounded neighbour', function (int $post): void {
    $seal = aaSealOf(aaDelete($post));

    expect(aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seal])))->toBe(['post' => $post]);

    // The body a client holding the key as a Number would write.
    $rounded = rtrim(strtr(base64_encode('{"post":'.json_encode((float) $post).'}'), '+/', '-_'), '=').'.'.explode('.', $seal)[1];

    expect(fn () => aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $rounded])))
        ->toThrow(ValidationException::class, 'did not issue for this action');
})->with([
    '2^53 + 1' => [9007199254740993],
    'PHP_INT_MAX' => [PHP_INT_MAX],
]);

it('opens a seal issued under a key the application has since rotated out', function (): void {
    $seal = aaSealOf(aaDelete(7));
    $old = config('app.key');

    config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    config()->set('app.previous_keys', [$old]);
    app()->forgetInstance('encrypter');

    expect(aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seal])))->toBe(['post' => 7]);

    config()->set('app.previous_keys', []);
    app()->forgetInstance('encrypter');

    expect(fn () => aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seal])))->toThrow(ValidationException::class);
});

// Review round two of the close-out, B-F1: the key is the encrypter's own, so a key the
// application parses loosely and strict base64 rejects cannot leave the MAC keyed by nothing.
it('seals under the key the application parsed, never an empty one', function (): void {
    $encoded = base64_encode(random_bytes(32));
    config()->set('app.key', 'base64:'.substr($encoded, 0, 10).'!'.substr($encoded, 10));
    app()->forgetInstance('encrypter');

    $body = rtrim(strtr(base64_encode('{"post":999}'), '+/', '-_'), '=');
    $mac = hash_hmac('sha256', 'post /aa/delete'."\0".$body, hash_hmac('sha256', 'oriel.action-arguments', '', true), true);
    $forged = $body.'.'.rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');

    expect(aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => aaSealOf(aaDelete(7))])))->toBe(['post' => 7])
        ->and(fn () => aaDelete(0)->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $forged])))->toThrow(ValidationException::class);
});

it('treats a GET or a HEAD in any case as posting nothing, and keeps a float a float', function (): void {
    foreach (['GET', 'Get', 'head'] as $method) {
        expect(aaProps(Action::make('A')->key('a')->action('/aa/look')->method($method)->arguments(['x' => 1])))->not->toHaveKey('arguments');
    }

    $seal = aaSealOf(Action::make('Rate')->key('rate')->action('/aa/rate')->arguments(['rate' => 1.0]));

    expect(Action::make('Rate')->action('/aa/rate')->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $seal]))['rate'])->toBe(1.0);
});

it('puts no seal on an action that posts nothing, and none for arguments it was not given', function (): void {
    expect(aaProps(Action::make('A')->key('a')->url('/a')->arguments(['x' => 1])))->not->toHaveKey('arguments')
        ->and(aaProps(Action::make('A')->key('a')->action('/a')->method('get')->arguments(['x' => 1])))->not->toHaveKey('arguments')
        ->and(aaProps(Action::make('A')->key('a')->action('/a')))->not->toHaveKey('arguments')
        ->and(aaProps(Action::make('A')->key('a')->action('/a')->arguments([])))->not->toHaveKey('arguments')
        // The positive control.
        ->and(aaProps(Action::make('A')->key('a')->action('/a')->arguments(['x' => 1])))->toHaveKey('arguments');
});

it('refuses arguments it cannot seal, by name', function (Closure $build, string $message): void {
    expect(fn () => $build()->toNode())->toThrow(Exception::class, $message);
})->with([
    'an object' => [fn () => Action::make('Delete')->key('delete')->action('/aa/delete')->arguments(['post' => new stdClass]), 'not an object'],
    'a list, not a map' => [fn () => Action::make('Delete')->key('delete')->action('/aa/delete')->arguments([7]), 'a key that is not a name'],
    'a url drawn from them' => [fn () => Action::make('Delete')->key('delete')->action(fn (array $arguments): string => '/aa/delete/'.$arguments['post'])->arguments(['post' => 7]), 'draws its action() url from $arguments'],
]);

// The actions residue, member 8 (ADR-0117's R3-3, filed after its widening was reverted in round
// four): the refusal read a parameter's NAME, so a closure reading the arguments off the action or
// `$component` sealed a url no handler rebuilds, and the name-based widening then refused closures
// that read only their record (R4-2). The page now measures it: the url its handler would rebuild,
// with no arguments, against the one it seals.
it('refuses a url read from the arguments however the closure reaches them', function (Closure $build): void {
    expect(fn () => $build()->toNode())->toThrow(LogicException::class, 'draws its action() url from $arguments');
})->with([
    'off the action' => [fn () => Action::make('Delete')->key('delete')->action(fn (Action $action): string => '/aa/delete/'.$action->getArguments()['post'])->arguments(['post' => 7])],
    'off $component' => [fn () => Action::make('Delete')->key('delete')->action(fn (Component $component): string => '/aa/delete/'.($component instanceof Action ? $component->getArguments()['post'] : ''))->arguments(['post' => 7])],
    'through use' => [function (): Action {
        $delete = Action::make('Delete')->key('delete')->arguments(['post' => 7]);

        return $delete->action(fn (): string => '/aa/delete/'.$delete->getArguments()['post']);
    }],
    'defaulting without them' => [fn () => Action::make('Delete')->key('delete')->action(fn (array $arguments): string => '/aa/delete/'.($arguments['post'] ?? 'all'))->arguments(['post' => 7])],
]);

it('seals a url closure that reaches the action or asks for the arguments but draws the same url', function (Closure $build): void {
    $action = $build();

    expect(aaProps($action))->toHaveKey('arguments')
        ->and(SealedArguments::open($action->requireArgumentsTarget(), aaProps($action)['arguments']))->toBe(['post' => 7]);
})->with([
    // R4-2's shape: the widening refused it, claiming it read the arguments.
    'the action and its record' => [fn () => Action::make('Delete')->key('delete')->record(null)->action(fn (Action $action, ?Model $record): string => '/aa/delete/'.($record?->getKey() ?? 'none'))->arguments(['post' => 7])],
    'the arguments, unused' => [fn () => Action::make('Delete')->key('delete')->action(fn (array $arguments): string => '/aa/delete')->arguments(['post' => 7])],
]);

// ---- The second submit ----

it('makes v5\'s second submit: a gray button drawing its own arguments over its parent\'s, sealed to the parent', function (): void {
    $create = Action::make('Create')->key('create')->action('/aa/create')->arguments(['source' => 'toolbar'])->schema([TextInput::make('title')]);
    $another = $create->makeModalSubmitAction('createAnother', arguments: ['another' => true])->keepOpen();
    $node = $create->extraModalFooterActions([$another])->toNode();
    $footer = $node['slots']['modal-footer-actions'][0];

    expect($footer['key'])->toBe('createAnother')
        ->and($footer['props'])->toMatchArray(['label' => 'Create another', 'color' => 'gray', 'variant' => 'button', 'submitsModal' => true, 'keepsModalOpen' => true])
        ->and($footer['props'])->not->toHaveKey('action')
        ->and($footer['props'])->not->toHaveKey('modal')
        ->and($create->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $footer['props']['arguments']])))->toBe(['source' => 'toolbar', 'another' => true])
        // The modal's own submit carries the parent's arguments alone.
        ->and($create->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $node['props']['arguments']])))->toBe(['source' => 'toolbar']);
});

it('lets the second submit\'s own arguments win over its parent\'s, as v5 merges them at the call', function (): void {
    $create = Action::make('Create')->key('create')->action('/aa/create')->arguments(['another' => false, 'source' => 'toolbar'])->schema([TextInput::make('title')]);
    $node = $create->extraModalFooterActions([$create->makeModalSubmitAction('createAnother', arguments: ['another' => true])])->toNode();

    expect($create->argumentsFromRequest(aaRequest([SealedArguments::REQUEST_KEY => $node['slots']['modal-footer-actions'][0]['props']['arguments']])))->toBe(['another' => true, 'source' => 'toolbar']);
});

it('refuses a second submit drawn where it cannot submit its modal, by name', function (Closure $build, string $message): void {
    expect(fn () => $build()->toNode())->toThrow(LogicException::class, $message);
})->with([
    'outside its parent\'s footer' => [function (): Action {
        $create = Action::make('Create')->key('create')->action('/aa/create')->schema([TextInput::make('title')]);

        return Action::make('Other')->key('other')->action('/aa/other')->schema([TextInput::make('x')])->extraModalFooterActions([$create->makeModalSubmitAction('createAnother')]);
    }, 'drawn outside the modal footer of the action that made it'],
    'on a confirmation' => [function (): Action {
        $archive = Action::make('Archive')->key('archive')->action('/aa/archive')->requiresConfirmation();

        return $archive->extraModalFooterActions([$archive->makeModalSubmitAction('archiveAll', ['all' => true])]);
    }, 'on an action with no schema()'],
    'with a url of its own' => [function (): Action {
        $create = Action::make('Create')->key('create')->action('/aa/create')->schema([TextInput::make('title')]);

        return $create->extraModalFooterActions([$create->makeModalSubmitAction('createAnother')->url('/elsewhere')]);
    }, 'declares no url() of its own'],
]);

// ---- Parents: $parentAction->getArguments() ----

it('reads a parent\'s arguments off its entry in the chain in the handler, opened against the parent\'s key', function (): void {
    $plan = Action::make('Plan')->key('plan')->action('/aa/plan')->arguments(['number' => 1])->schema([TextInput::make('title')]);
    $seal = aaSealOf($plan);

    $mounted = MountedAction::fromRequest(aaRequest([MountedAction::REQUEST_KEY => [['key' => 'plan', 'state' => ['title' => 'x'], SealedArguments::CHAIN_KEY => $seal]]]), $plan);
    $bare = MountedAction::fromRequest(aaRequest([MountedAction::REQUEST_KEY => [['key' => 'plan', 'state' => []]]]), $plan);
    $borrowed = MountedAction::fromRequest(aaRequest([MountedAction::REQUEST_KEY => [['key' => 'plan', 'state' => [], SealedArguments::CHAIN_KEY => aaSealOf(aaDelete(7))]]]), $plan);

    expect($mounted?->getArguments())->toBe(['number' => 1])
        ->and($bare?->getArguments())->toBe([])
        ->and(fn () => $borrowed?->getArguments())->toThrow(ValidationException::class);
});

it('reads no arguments for a parent that posts nothing and whose entry carries no seal', function (): void {
    $preview = Action::make('Preview')->key('preview')->modalContent([Text::make('A look.')]);

    $mounted = MountedAction::fromRequest(aaRequest([MountedAction::REQUEST_KEY => [['key' => 'preview', 'state' => []]]]), $preview);

    expect($mounted?->getArguments())->toBe([]);
});

// Review round two of the close-out, B-F2: a reader adding a seal to such a parent's entry is
// refused, not answered with a 500.
it('refuses a seal a reader added to the entry of a parent that posts nothing', function (): void {
    $preview = Action::make('Preview')->key('preview')->modalContent([Text::make('A look.')]);

    $mounted = MountedAction::fromRequest(aaRequest([MountedAction::REQUEST_KEY => [['key' => 'preview', 'state' => [], SealedArguments::CHAIN_KEY => 'x.y']]]), $preview);

    expect(fn () => $mounted?->getArguments())->toThrow(ValidationException::class, 'did not issue for this action');
});

it('hands a nested modal\'s closures its parents\' declared arguments on the page, whatever the chain posts', function (): void {
    $scope = aaScope($this, [
        'state' => ['parents' => ''],
        'updated' => null,
        'action' => 'second',
        Page::REACTIVE_OPENING_KEY => ['parents'],
        Page::REACTIVE_PARENTS_KEY => [['key' => 'plan', 'state' => ['title' => 'Q3'], SealedArguments::CHAIN_KEY => 'forged.seal']],
    ]);

    expect($scope['children'][0]['props']['default'] ?? null)->toBe('plan=1,second=2');
});

it('hands a mount its own declared arguments and its parent\'s', function (): void {
    aaScope($this, [
        'state' => [],
        'updated' => null,
        'action' => 'check',
        Page::REACTIVE_OPENING_KEY => [],
        Page::REACTIVE_MOUNTING_KEY => true,
        Page::REACTIVE_PARENTS_KEY => [['key' => 'plan', 'state' => ['title' => 'Q3']]],
    ]);

    expect(AaSpy::$seen)->toBe([[['scope' => 'draft'], ['number' => 1]]]);
});
