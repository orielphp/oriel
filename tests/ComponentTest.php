<?php

use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Card;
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
    expect(Card::make()->header([])->toNode())->toBe(['type' => 'card']);
});

it('rejects the default slot name', function () {
    Card::make()->slot('default', [Text::make('nope')]);
})->throws(InvalidArgumentException::class);

it('emits node keys in canonical order', function () {
    $node = Card::make()
        ->schema([Text::make('body')])
        ->header([Heading::make('title')->level(2)])
        ->key('card')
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

it('builds a badge tone prop', function () {
    expect(Badge::make()->tone('info')->toNode())->toBe([
        'type' => 'badge',
        'props' => ['tone' => 'info'],
    ]);
});

it('serializes an envelope to canonical json', function () {
    $json = Envelope::make(Text::make('hé / hi'))->toJson();

    expect($json)->toBe('{"protocol":1,"schema":{"type":"text","props":{"content":"hé / hi"}}}');
});
