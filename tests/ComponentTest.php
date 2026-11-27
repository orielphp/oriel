<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Envelope;

it('emits only the type for a bare node', function () {
    expect(Stack::make()->toNode())->toBe(['type' => 'stack']);
});

it('omits empty children per canonical form', function () {
    expect(Badge::make()->schema([])->toNode())->toBe(['type' => 'badge']);
});

it('omits empty slots per canonical form', function () {
    expect(Stack::make()->slot('header', [])->toNode())->toBe(['type' => 'stack']);
});

it('refuses arguments to a make() that takes none, and names schema()', function () {
    Stack::make([Text::make('dropped')]);
})->throws(InvalidArgumentException::class, 'schema([...])');

it('still builds children through schema() after the make() guard', function () {
    expect(Stack::make()->schema([Text::make('kept')])->toNode()['children'])->toHaveCount(1);
});

it('rejects the default slot name', function () {
    Stack::make()->slot('default', [Text::make('nope')]);
})->throws(InvalidArgumentException::class);

it('rejects slot names that are not kebab-case', function (string $name) {
    Stack::make()->slot($name, [Text::make('nope')]);
})->with(['Header', 'DEFAULT', '', '0', 'has space', '-leading'])->throws(InvalidArgumentException::class);

it('rejects an empty key', function () {
    Text::make('x')->key('');
})->throws(InvalidArgumentException::class);

it('rejects a cyclic component tree', function () {
    $stack = Stack::make();
    $stack->schema([$stack]);

    $stack->toNode();
})->throws(LogicException::class);

it('serializes the same instance reused as siblings', function () {
    $text = Text::make('x');

    expect(Stack::make()->schema([$text, $text])->toNode()['children'])->toHaveCount(2);
});

it('emits node keys in canonical order', function () {
    $node = Stack::make()
        ->schema([Text::make('body')])
        ->slot('header', [Heading::make('title')->level(2)])
        ->key('stack')
        ->toNode();

    expect(array_keys($node))->toBe(['type', 'key', 'slots', 'children']);
});

it('supports make sugar and setter equally', function () {
    expect(Text::make('hello')->toNode())->toBe(Text::make()->content('hello')->toNode())
        ->and(Heading::make('hi')->toNode())->toBe(Heading::make()->content('hi')->toNode());
});

it('wraps the badge make label into a text child', function () {
    expect(Badge::make('New')->toNode())
        ->toBe(Badge::make()->schema([Text::make('New')])->toNode());
});

it('builds a badge color prop', function () {
    expect(Badge::make()->color('danger')->toNode())->toBe([
        'type' => 'badge',
        'props' => ['color' => 'danger'],
    ]);
});

it('omits the default primary badge color per canonical form', function () {
    expect(Badge::make()->color('primary')->toNode())->toBe(['type' => 'badge']);
});

it('supports action make sugar and the label setter equally', function () {
    expect(Action::make('Save')->toNode())->toBe(Action::make()->label('Save')->toNode());
});

it('omits default-valued action props per canonical form', function () {
    expect(
        Action::make('Save')
            ->action('/save')
            ->method('post')
            ->color('primary')
            ->disabled(false)
            ->toNode()
    )->toBe([
        'type' => 'action',
        'props' => ['label' => 'Save', 'action' => '/save'],
    ]);
});

it('emits non-default action props', function () {
    expect(
        Action::make('Delete')
            ->action('/thing')
            ->method('delete')
            ->color('danger')
            ->disabled()
            ->toNode()
    )->toBe([
        'type' => 'action',
        'props' => [
            'label' => 'Delete',
            'action' => '/thing',
            'method' => 'delete',
            'color' => 'danger',
            'disabled' => true,
        ],
    ]);
});

// hiddenLabel() is a shared HasLabel setter. An action refuses it and names icon() with
// iconButton() instead, the icon-only form that keeps the label as the accessible name; the
// field-side behaviour is in FieldsTest.php.
it('rejects hiddenLabel on an action, since it would render an invisible button', function () {
    Action::make('Save')->hiddenLabel();
})->throws(InvalidArgumentException::class, 'icon');

it('rejects an action that sets both url and action, url first', function () {
    Action::make('x')->url('/a')->action('/b');
})->throws(InvalidArgumentException::class);

it('rejects an action that sets both action and url, action first', function () {
    Action::make('x')->action('/b')->url('/a');
})->throws(InvalidArgumentException::class);

it('omits urlInNewTab when false', function () {
    expect(Action::make('Docs')->url('/docs')->openUrlInNewTab(false)->toNode())->toBe([
        'type' => 'action',
        'props' => ['label' => 'Docs', 'url' => '/docs'],
    ]);
});

it('fills a bare confirmation with the localized default labels', function () {
    // A bare confirmation does not serialize as {}: its heading and its submit and cancel labels
    // are always-present translated defaults.
    $json = json_encode(
        Action::make('Go')->action('/x')->requiresConfirmation()->toNode(),
        JSON_UNESCAPED_SLASHES,
    );

    expect($json)->toBe('{"type":"action","props":{"label":"Go","action":"/x","modal":{"heading":"Go","description":"Are you sure you would like to do this?","submitLabel":"Confirm","cancelLabel":"Cancel","icon":"triangle-alert"},"confirm":true}}');
});

it('carries modal overrides in the modal prop regardless of setter order', function () {
    $json = json_encode(
        Action::make('Reset')
            ->action('/x')
            ->modalHeading('Sure?')
            ->requiresConfirmation()
            ->modalSubmitActionLabel('Yes')
            ->toNode(),
        JSON_UNESCAPED_SLASHES,
    );

    expect($json)->toBe('{"type":"action","props":{"label":"Reset","action":"/x","modal":{"heading":"Sure?","submitLabel":"Yes","description":"Are you sure you would like to do this?","cancelLabel":"Cancel","icon":"triangle-alert"},"confirm":true}}');
});

it('serializes an envelope to canonical json', function () {
    $json = Envelope::make(Text::make('hé / hi'))->toJson();

    expect($json)->toBe('{"protocol":1,"schema":{"type":"text","props":{"content":"hé / hi"}}}');
});

it('throws on unencodable payloads even with the partial output flag', function () {
    Envelope::make(Text::make("\xB1\x31"))->toJson(JSON_PARTIAL_OUTPUT_ON_ERROR);
})->throws(JsonException::class);

it('exposes the envelope as Arrayable and JsonSerializable delegating to toArray', function () {
    $envelope = Envelope::make(Text::make('hi'));
    $expected = ['protocol' => 1, 'schema' => ['type' => 'text', 'props' => ['content' => 'hi']]];

    expect($envelope)->toBeInstanceOf(Arrayable::class)
        ->and($envelope)->toBeInstanceOf(JsonSerializable::class)
        ->and($envelope->toArray())->toBe($expected)
        ->and($envelope->jsonSerialize())->toBe($expected)
        ->and(json_encode($envelope))->toBe(json_encode($envelope->toArray()));
});
