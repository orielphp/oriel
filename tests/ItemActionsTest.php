<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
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

it('refuses a request with no item where the route is only reached from one, and reads the item when it is there', function () {
    try {
        MountedItem::fromRequestOrFail(Request::create('/', 'POST'), membersRepeater());
        $this->fail('A request with no item was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([MountedItem::REQUEST_KEY => [__('oriel::actions.item_malformed')]]);
    }

    expect(MountedItem::fromRequestOrFail(itemRequest('members', 1, [['email' => 'a@b.c'], ['email' => 'd@e.f']]), membersRepeater())->getIndex())->toBe(1);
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

it('refuses rows past the field\'s maxItems, as the ordinary submit does, and reads rows at it', function () {
    $rows = fn (int $count): array => array_fill(0, $count, ['email' => 'a@b.c']);
    $field = membersRepeater()->maxItems(2);

    expect(fn () => MountedItem::fromRequest(itemRequest('members', 0, $rows(3)), $field))->toThrow(ValidationException::class)
        ->and(MountedItem::fromRequest(itemRequest('members', 0, $rows(2)), $field)?->getIndex())->toBe(0);
});

it('reads a maxItems() closure as no bound, since a bare request has no form state to ask it with', function () {
    $field = membersRepeater()->maxItems(fn (): int => 1);

    expect(MountedItem::fromRequest(itemRequest('members', 0, array_fill(0, 3, ['email' => 'a@b.c'])), $field)?->getIndex())->toBe(0);
});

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

/*
 * The ADR-0112 flags hold on an answer: `fillState()` refuses, as a 422 naming the field, a list that
 * grows under addable(false) or shrinks under deletable(false). A row's record key is its identity
 * where it has one, so a keyed row dropped is a removal and a keyless row appearing is an addition
 * even when the count is unchanged; a row without one is counted.
 */
function flaggedItem(string $kind, array $flags, array $rows, ?Model $record = null): MountedItem
{
    $field = match ($kind) {
        'repeater' => Repeater::make('members')->schema([TextInput::make('email')]),
        'simple' => Repeater::make('members')->simple(TextInput::make('email')->label('Email')),
        'builder' => Builder::make('members')->blocks([Block::make('note')->schema([TextInput::make('email')])]),
    };

    foreach ($flags as $flag => $value) {
        $field->{$flag}($value);
    }

    return MountedItem::fromRequest(itemRequest('members', 0, $rows), $field->extraItemActions([Action::make('Act')->action('/act')]), $record);
}

function rowsOf(string $kind, array $emails, array $keys = []): array
{
    return array_map(fn (string $email, int $position): array|string => match ($kind) {
        'simple' => $email,
        'builder' => ['type' => 'note', 'data' => ['email' => $email]],
        default => ['email' => $email, ...(isset($keys[$position]) ? ['__key' => $keys[$position]] : [])],
    }, $emails, array_keys($emails));
}

it('refuses an answer that adds an item under addable(false), and one that removes an item under deletable(false)', function (string $kind) {
    $held = rowsOf($kind, ['a', 'b']);

    $refused = function (array $flags, array $answer) use ($kind, $held): ?string {
        try {
            flaggedItem($kind, $flags, $held)->fillState($answer);
        } catch (ValidationException $e) {
            return array_key_first($e->errors());
        }

        return null;
    };

    $grown = rowsOf($kind, ['a', 'b', 'c']);
    $shrunk = rowsOf($kind, ['a']);
    $edited = rowsOf($kind, ['b', 'z']);

    expect($refused(['addable' => false], $grown))->toBe('members')
        ->and($refused(['deletable' => false], $shrunk))->toBe('members')
        ->and($refused(['addable' => false, 'deletable' => false], $grown))->toBe('members')
        ->and($refused(['addable' => false, 'deletable' => false], $shrunk))->toBe('members');

    // The positive controls: each flag forbids only its own direction, and an answer that keeps the
    // count passes under both.
    expect($refused([], $grown))->toBeNull()
        ->and($refused([], $shrunk))->toBeNull()
        ->and($refused(['addable' => false], $shrunk))->toBeNull()
        ->and($refused(['deletable' => false], $grown))->toBeNull()
        ->and($refused(['addable' => false, 'deletable' => false], $edited))->toBeNull()
        ->and($refused(['addable' => false, 'deletable' => false], array_reverse($held)))->toBeNull();
})->with(['a plain repeater' => 'repeater', 'a simple repeater' => 'simple', 'a builder' => 'builder']);

it('reads a keyed row as its identity: a dropped record is a removal and a new keyless row an addition, whatever the count', function () {
    $held = rowsOf('repeater', ['a', 'b'], [1, 2]);
    $swapped = rowsOf('repeater', ['a', 'new'], [1]);

    expect(fn () => flaggedItem('repeater', ['deletable' => false], $held)->fillState($swapped))->toThrow(ValidationException::class)
        ->and(fn () => flaggedItem('repeater', ['addable' => false], $held)->fillState($swapped))->toThrow(ValidationException::class);

    // A move, and an edit of the same records, change neither.
    expect(flaggedItem('repeater', ['addable' => false, 'deletable' => false], $held)->fillState(rowsOf('repeater', ['b', 'a'], [2, 1])))
        ->toBe(['members' => [['email' => 'b', '__key' => 2], ['email' => 'a', '__key' => 1]]]);

    // Keyless rows the reader added in the browser and the answer swaps keep their count.
    expect(flaggedItem('repeater', ['addable' => false, 'deletable' => false], rowsOf('repeater', ['x', 'y']))->fillState(rowsOf('repeater', ['y', 'q'])))
        ->toBe(['members' => [['email' => 'y'], ['email' => 'q']]]);
});

it('counts a key as often as it appears, so a duplicate cannot stand in for a record', function (array $held, array $answer, string $flag, bool $refused) {
    $run = fn () => flaggedItem('repeater', [$flag => false], rowsOf('repeater', array_column($held, 0), array_column($held, 1)))
        ->fillState(rowsOf('repeater', array_column($answer, 0), array_column($answer, 1)));

    $refused ? expect($run)->toThrow(ValidationException::class) : expect($run())->toHaveKey('members');
})->with([
    'a new key in place of a held one, under addable' => [[['a', 1], ['b', 2]], [['a', 1], ['b', 3]], 'addable', true],
    'a key the list never held, under addable' => [[['a', 1]], [['a', 1], ['z', 99]], 'addable', true],
    'a keyless row lost to a keyed one, under deletable' => [[['a', 1], ['b', null]], [['a', 1], ['b', 2]], 'deletable', true],
    'a keyless row lost to a duplicate, under deletable' => [[['a', 1], ['b', null]], [['a', 1], ['a', 1]], 'deletable', true],
    'a duplicated held key hiding a removal, under deletable' => [[['a', 1], ['a', 1]], [['a', 1], ['x', null]], 'deletable', true],
    'the same rows and keys, moved' => [[['a', 1], ['b', null]], [['b', null], ['a', 1]], 'deletable', false],
    'a keyed row kept and edited, under addable' => [[['a', 1], ['b', 2]], [['a2', 1], ['b2', 2]], 'addable', false],
]);

it('evaluates a flag closure against the record the handler lent, and reads a create when none was or it was just saved', function (string $flag, array $held, array $answer) {
    $draft = new User;
    $saved = (new User)->forceFill(['id' => 5]);
    $saved->exists = true;
    $justSaved = (new User)->forceFill(['id' => 6]);
    $justSaved->exists = true;
    $justSaved->wasRecentlyCreated = true;

    $flags = [$flag => fn (?Model $record, string $operation): bool => $record !== null && $operation === 'edit'];

    expect(fn () => flaggedItem('repeater', $flags, $held)->fillState($answer))->toThrow(ValidationException::class)
        ->and(fn () => flaggedItem('repeater', $flags, $held, $draft)->fillState($answer))->toThrow(ValidationException::class)
        ->and(fn () => flaggedItem('repeater', $flags, $held, $justSaved)->fillState($answer))->toThrow(ValidationException::class)
        ->and(flaggedItem('repeater', $flags, $held, $saved)->fillState($answer))->toHaveKey('members');
})->with([
    'addable' => ['addable', rowsOf('repeater', ['a']), rowsOf('repeater', ['a', 'b'])],
    'deletable' => ['deletable', rowsOf('repeater', ['a', 'b']), rowsOf('repeater', ['a'])],
]);

it('reads a record key a list did not hold as an addition, though it is not keyless', function () {
    $held = rowsOf('repeater', ['a'], [1]);
    $grown = rowsOf('repeater', ['a', 'b'], [1, 2]);

    expect(fn () => flaggedItem('repeater', ['addable' => false], $held)->fillState($grown))->toThrow(ValidationException::class)
        ->and(flaggedItem('repeater', ['deletable' => false], $held)->fillState($grown))->toHaveKey('members');
});

it('names a dotted field at its own path in the refusal', function () {
    $field = Repeater::make('meta.members')->schema([TextInput::make('email')])->addable(false)->extraItemActions([Action::make('Act')->action('/act')]);
    $item = MountedItem::fromRequest(itemRequest('meta.members', 0, [['email' => 'a']]), $field);

    try {
        $item->fillState([['email' => 'a'], ['email' => 'b']]);
    } catch (ValidationException $e) {
        expect(array_key_first($e->errors()))->toBe('meta.members')
            ->and($e->errors()['meta.members'][0])->toBe(__('oriel::actions.item_not_addable'));

        return;
    }

    $this->fail('the answer was not refused');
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
