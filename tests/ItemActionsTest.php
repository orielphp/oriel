<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Actions\MountedItem;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Text;

/*
 * v5's extraItemActions() on a Repeater and a Builder: actions declared once, drawn in every item,
 * whose handler reads the item it was clicked in through MountedItem.
 */

function membersRepeater(): Repeater
{
    return Repeater::make('members')->schema([
        TextInput::make('email')->label('Email')->email()->required(),
        TextInput::make('age')->label('Age')->numeric(),
    ])->extraItemActions([
        Action::make('Send email')->key('send-email')->action('/members/email'),
    ]);
}

function itemRequest(string $field, int|string $index, array $rows, array $extra = []): Request
{
    return Request::create('/', 'POST', [MountedItem::REQUEST_KEY => ['field' => $field, 'index' => $index, 'state' => $rows], ...$extra]);
}

it('draws the item actions once, in a slot, and nothing when there are none', function () {
    $node = membersRepeater()->toNode();

    expect($node['slots']['item-actions'])->toBe([
        ['type' => 'action', 'key' => 'send-email', 'props' => ['label' => 'Send email', 'action' => '/members/email']],
    ])
        ->and(Repeater::make('members')->schema([TextInput::make('email')])->toNode())->not->toHaveKey('slots.item-actions');
});

it('takes a list, a closure answering an action and a closure answering a list', function () {
    $node = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
        Action::make('One')->action('/one'),
        fn () => Action::make('Two')->action('/two'),
        fn () => [Action::make('Three')->action('/three'), Action::make('Four')->action('/four')],
    ])->extraItemActions([Action::make('Five')->action('/five')])->toNode();

    expect(array_column(array_column($node['slots']['item-actions'], 'props'), 'label'))->toBe(['One', 'Two', 'Three', 'Four', 'Five']);
});

it('draws them on a builder too', function () {
    $node = Builder::make('content')->blocks([Block::make('note')->schema([TextInput::make('text')])])
        ->extraItemActions([Action::make('Pin')->action('/pin')])->toNode();

    expect($node['slots']['item-actions'][0]['props']['label'])->toBe('Pin');
});

it('draws them beside a simple and a table repeater, which each carry them in their rows', function () {
    $simple = Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag'))->extraItemActions([Action::make('Copy')->action('/copy')])->toNode();

    expect($simple['slots']['item-actions'][0]['props']['label'])->toBe('Copy');
});

it('leaves out an item action its own visibility hides', function () {
    $node = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
        Action::make('Hidden')->action('/h')->visible(false),
        Action::make('Shown')->action('/s')->visible(true),
    ])->toNode();

    expect(array_column(array_column($node['slots']['item-actions'], 'props'), 'label'))->toBe(['Shown']);
});

it('refuses an item action that cannot post from an item', function (Closure $action, string $needle) {
    expect(fn () => Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([$action()])->toNode())
        ->toThrow(InvalidArgumentException::class, $needle);
})->with([
    'no handler' => [fn () => Action::make('Nothing'), 'names no handler'],
    'a url' => [fn () => Action::make('Visit')->url('/somewhere'), 'visits a url'],
    'saving the form' => [fn () => Action::make('Save')->savesForm(), 'saves the form'],
    'a modal form' => [fn () => Action::make('Ask')->action('/ask')->schema([TextInput::make('why')]), 'opens a modal'],
    'a key binding' => [fn () => Action::make('Bound')->action('/bound')->keyBindings('mod+e'), 'keyBindings()'],
    'a record reader' => [fn () => Action::make('Reads')->action('/reads')->visible(fn ($record): bool => true), 'reads $record'],
    'a delete verb' => [fn () => Action::make('Drop')->action('/drop')->method('delete'), 'uses a verb'],
    'a placeholder' => [fn () => Action::make('Keyed')->action('/items/{key}'), 'placeholder'],
]);

it('refuses something that is not an action', function () {
    expect(fn () => Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([Text::make('Not an action')])->toNode())
        ->toThrow(InvalidArgumentException::class, 'takes actions');
});

it('refuses item actions where the item header is turned off, since nothing else draws them', function () {
    expect(fn () => membersRepeater()->itemHeaders(false)->toNode())
        ->toThrow(InvalidArgumentException::class, 'extraItemActions()')
        ->and(fn () => Builder::make('content')->blocks([Block::make('note')->schema([TextInput::make('text')])])->extraItemActions([Action::make('Pin')->action('/pin')])->blockHeaders(false)->toNode())
        ->toThrow(InvalidArgumentException::class, 'extraItemActions()');
});

it('keeps a confirmation on an item action, which asks before the post', function () {
    $node = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([
        Action::make('Remove access')->action('/revoke')->requiresConfirmation(),
    ])->toNode();

    expect($node['slots']['item-actions'][0]['props'])->toHaveKey('confirm');
});

// ---- MountedItem ----

it('reads nothing when the request came from no item', function () {
    expect(MountedItem::fromRequest(Request::create('/', 'POST'), membersRepeater()))->toBeNull();
});

it('refuses a payload that names another field, a row that is not there, or rows that are not a list', function (mixed $payload) {
    $request = Request::create('/', 'POST', [MountedItem::REQUEST_KEY => $payload]);

    expect(fn () => MountedItem::fromRequest($request, membersRepeater()))->toThrow(ValidationException::class);
})->with([
    'another field' => [['field' => 'other', 'index' => 0, 'state' => [['email' => 'a@b.c']]]],
    'a position past the rows' => [['field' => 'members', 'index' => 1, 'state' => [['email' => 'a@b.c']]]],
    'a negative position' => [['field' => 'members', 'index' => -1, 'state' => [['email' => 'a@b.c']]]],
    'a position that is not a number' => [['field' => 'members', 'index' => 'x', 'state' => [['email' => 'a@b.c']]]],
    'rows keyed by name' => [['field' => 'members', 'index' => 0, 'state' => ['a' => ['email' => 'a@b.c']]]],
    'no rows' => [['field' => 'members', 'index' => 0]],
    'a payload that is not a map' => ['members'],
]);

it('answers the position, and the raw item cut to the fields the schema declares', function () {
    $rows = [
        ['email' => 'ada@example.test', 'age' => '36', 'stowaway' => 'x'],
        ['email' => 'not an email', 'age' => 'old', 'secret' => 'y'],
    ];

    $item = MountedItem::fromRequest(itemRequest('members', 1, $rows), membersRepeater());

    expect($item->getIndex())->toBe(1)
        ->and($item->getRawItemState())->toBe(['email' => 'not an email', 'age' => 'old'])
        ->and($item->getState())->toBe([['email' => 'ada@example.test', 'age' => '36'], ['email' => 'not an email', 'age' => 'old']]);
});

it('takes a position posted as a numeric string', function () {
    $item = MountedItem::fromRequest(itemRequest('members', '0', [['email' => 'ada@example.test']]), membersRepeater());

    expect($item->getIndex())->toBe(0);
});

it('validates the item alone with the rules its field composes, casting numbers', function () {
    $rows = [['email' => 'ada@example.test', 'age' => '36'], ['email' => 'broken', 'age' => 'old']];

    $valid = MountedItem::fromRequest(itemRequest('members', 0, $rows), membersRepeater());

    expect($valid->getItemState())->toBe(['email' => 'ada@example.test', 'age' => 36.0]);
});

it('stops on an invalid item and reports its fields at their own paths, and no other item is judged', function () {
    $rows = [['email' => 'ada@example.test'], ['email' => 'broken', 'age' => 'old']];

    $invalid = MountedItem::fromRequest(itemRequest('members', 1, $rows), membersRepeater());

    try {
        $invalid->getItemState();
        $this->fail('an invalid item must stop the action');
    } catch (ValidationException $exception) {
        expect(array_keys($exception->errors()))->toBe(['members.1.email', 'members.1.age']);
    }

    // The positive control: the same field, the other item, is judged and passes even though the
    // first row of a wholly invalid list would have failed a whole-field validation.
    $siblingBroken = [['email' => 'broken'], ['email' => 'grace@example.test']];

    expect(MountedItem::fromRequest(itemRequest('members', 1, $siblingBroken), membersRepeater())->getItemState())->toBe(['email' => 'grace@example.test']);
});

it('drops a field the reader may not write from the validated item', function () {
    $repeater = Repeater::make('members')->schema([
        TextInput::make('email')->email(),
        TextInput::make('role')->disabled(),
    ])->extraItemActions([Action::make('Send')->action('/send')]);

    $item = MountedItem::fromRequest(itemRequest('members', 0, [['email' => 'ada@example.test', 'role' => 'owner']]), $repeater);

    expect($item->getItemState())->toBe(['email' => 'ada@example.test'])
        ->and($item->getRawItemState())->toBe(['email' => 'ada@example.test', 'role' => 'owner']);
});

it('carries a record key beside the item, and keeps it through the rows', function () {
    $rows = [['email' => 'ada@example.test', '__key' => 7], ['email' => 'grace@example.test']];

    $item = MountedItem::fromRequest(itemRequest('members', 0, $rows), membersRepeater());
    $keyless = MountedItem::fromRequest(itemRequest('members', 1, $rows), membersRepeater());

    expect($item->getRecordKey())->toBe(7)
        ->and($keyless->getRecordKey())->toBeNull()
        ->and($item->getRawItemState())->not->toHaveKey('__key')
        ->and($item->getState()[0]['__key'])->toBe(7)
        ->and($item->getState()[1])->not->toHaveKey('__key');
});

it('answers the state to write back, cut to the declared fields and keeping a record key', function () {
    $item = MountedItem::fromRequest(itemRequest('members', 0, [['email' => 'ada@example.test']]), membersRepeater());

    expect($item->fillState([
        ['email' => 'ada@example.test', 'junk' => 1, '__key' => 3],
        ['email' => 'new@example.test'],
    ]))->toBe(['members' => [['email' => 'ada@example.test', '__key' => 3], ['email' => 'new@example.test']]]);
});

it('refuses to fill a disabled field', function () {
    $repeater = Repeater::make('members')->schema([TextInput::make('email')])->disabled()->extraItemActions([Action::make('Send')->action('/send')]);
    $item = MountedItem::fromRequest(itemRequest('members', 0, [['email' => 'a@b.c']]), $repeater);

    expect(fn () => $item->fillState([['email' => 'x@y.z']]))->toThrow(LogicException::class, 'disabled');
});

it('reads a simple repeater, whose rows are the values themselves', function () {
    $repeater = Repeater::make('tags')->simple(TextInput::make('tag')->label('Tag')->required()->maxLength(4))->extraItemActions([Action::make('Copy')->action('/copy')]);

    $item = MountedItem::fromRequest(itemRequest('tags', 1, ['ok', 'far too long']), $repeater);

    expect($item->getRawItemState())->toBe('far too long')
        ->and($item->getState())->toBe(['ok', 'far too long']);

    expect(fn () => $item->getItemState())->toThrow(ValidationException::class)
        ->and(MountedItem::fromRequest(itemRequest('tags', 0, ['ok', 'far too long']), $repeater)->getItemState())->toBe('ok');
});

it('reads a builder block, its type beside its data', function () {
    $builder = Builder::make('content')->blocks([
        Block::make('note')->schema([TextInput::make('text')->required()]),
        Block::make('quote')->schema([TextInput::make('cite')->required()]),
    ])->extraItemActions([Action::make('Pin')->action('/pin')]);

    $rows = [
        ['type' => 'note', 'data' => ['text' => 'hello', 'stray' => 1]],
        ['type' => 'quote', 'data' => ['cite' => '']],
    ];

    $note = MountedItem::fromRequest(itemRequest('content', 0, $rows), $builder);

    expect($note->getRawItemState())->toBe(['type' => 'note', 'data' => ['text' => 'hello']])
        ->and($note->getItemState())->toBe(['type' => 'note', 'data' => ['text' => 'hello']]);

    $quote = MountedItem::fromRequest(itemRequest('content', 1, $rows), $builder);

    expect(fn () => $quote->getItemState())->toThrow(ValidationException::class);
});

it('seals an item action\'s arguments like any other action\'s, and the handler opens them', function () {
    $action = Action::make('Send')->action('/members/email')->arguments(['channel' => 'email']);
    $node = Repeater::make('members')->schema([TextInput::make('email')])->extraItemActions([$action])->toNode();
    $sealed = $node['slots']['item-actions'][0]['props']['arguments'];

    expect($sealed)->toBeString()->not->toContain('email')
        ->and($action->argumentsFromRequest(Request::create('/members/email', 'POST', ['_oriel_arguments' => $sealed])))->toBe(['channel' => 'email']);

    $forged = Request::create('/members/email', 'POST', ['_oriel_arguments' => $sealed.'x']);

    expect(fn () => $action->argumentsFromRequest($forged))->toThrow(ValidationException::class);
});

it('reads and validates a repeater whose field name is a path', function () {
    $repeater = Repeater::make('meta.members')->schema([TextInput::make('email')->email()->required()])->extraItemActions([Action::make('Send')->action('/send')]);
    $rows = [['email' => 'ada@example.test', 'stray' => 1], ['email' => '']];

    $good = MountedItem::fromRequest(itemRequest('meta.members', 0, $rows), $repeater);
    $bad = MountedItem::fromRequest(itemRequest('meta.members', 1, $rows), $repeater);

    expect($good->getRawItemState())->toBe(['email' => 'ada@example.test'])
        ->and($good->getItemState())->toBe(['email' => 'ada@example.test'])
        ->and($good->fillState($rows))->toBe(['meta.members' => [['email' => 'ada@example.test'], ['email' => '']]])
        ->and(fn () => $bad->getItemState())->toThrow(ValidationException::class);
});

it('does not judge the list itself when it validates one item', function () {
    $repeater = Repeater::make('members')->schema([TextInput::make('email')->email()->required()])->minItems(3)->extraItemActions([Action::make('Send')->action('/send')]);
    $rows = [['email' => 'ada@example.test'], ['email' => 'grace@example.test']];

    expect(MountedItem::fromRequest(itemRequest('members', 0, $rows), $repeater)->getItemState())->toBe(['email' => 'ada@example.test']);
});
