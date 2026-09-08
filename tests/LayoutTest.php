<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;

// ADR-0028: the bounded layout vocabulary, its canonical wire minimisation,
// and the construction guards that are the boundedness.

it('omits the grid columns prop at the Filament default of 2', function () {
    expect(Grid::make()->toNode())->toBe(['type' => 'grid'])
        ->and(Grid::make(2)->toNode())->toBe(['type' => 'grid'])
        ->and(Grid::make(['lg' => 2])->toNode())->toBe(['type' => 'grid']);
});

it('emits a bare int for the lg-up shorthand', function () {
    expect(Grid::make(3)->toNode())->toBe(['type' => 'grid', 'props' => ['columns' => 3]])
        ->and(Grid::make(['lg' => 3])->toNode())->toBe(['type' => 'grid', 'props' => ['columns' => 3]]);
});

it('minimises a breakpoint map canonically', function () {
    // null entries drop, a default of 1 drops beside other keys, and the
    // surviving keys order mobile-first regardless of authored order.
    $node = Grid::make(['xl' => 4, 'default' => 1, 'md' => 2, 'sm' => null])->toNode();

    expect($node)->toBe(['type' => 'grid', 'props' => ['columns' => ['md' => 2, 'xl' => 4]]]);
});

it('keeps a lone explicit default column count as an object', function () {
    // {default: 3} means 3 everywhere, which is not the bare-3 lg-up shorthand.
    expect(Grid::make(['default' => 3])->toNode())
        ->toBe(['type' => 'grid', 'props' => ['columns' => ['default' => 3]]]);
});

it('collapses an explicit all-breakpoints single column to the section default', function () {
    // {default: 1} is 1 everywhere, exactly the bare 1 the section omits.
    expect(Section::make()->columns(['default' => 1])->toNode())->toBe(['type' => 'section']);
});

it('applies per-type wire defaults for columns', function () {
    expect(Section::make()->columns(1)->toNode())->toBe(['type' => 'section'])
        ->and(Section::make()->columns(2)->toNode())->toBe(['type' => 'section', 'props' => ['columns' => 2]])
        ->and(Fieldset::make()->columns(2)->toNode())->toBe(['type' => 'fieldset'])
        ->and(Fieldset::make()->columns(3)->toNode())->toBe(['type' => 'fieldset', 'props' => ['columns' => 3]])
        ->and(Grid::make(1)->toNode())->toBe(['type' => 'grid', 'props' => ['columns' => 1]]);
});

it('rejects an out-of-vocabulary column count', function (int|array $columns) {
    Grid::make($columns);
})->with([
    'zero' => [0],
    'thirteen' => [13],
    'negative' => [-1],
    'zero in a map' => [['md' => 0]],
])->throws(InvalidArgumentException::class);

it('rejects an unknown breakpoint key', function () {
    Grid::make(['xs' => 2]);
})->throws(InvalidArgumentException::class, 'Unknown columns breakpoint "xs"');

it('rejects an all-null breakpoint map', function () {
    Grid::make(['md' => null]);
})->throws(InvalidArgumentException::class, 'at least one value');

it('emits a bare columnSpan for the lg-up shorthand and omits the implicit span of 1', function () {
    expect(Text::make('x')->columnSpan(2)->toNode())
        ->toBe(['type' => 'text', 'props' => ['content' => 'x', 'columnSpan' => 2]])
        ->and(Text::make('x')->columnSpan(['lg' => 2])->toNode())
        ->toBe(['type' => 'text', 'props' => ['content' => 'x', 'columnSpan' => 2]])
        ->and(Text::make('x')->columnSpan(1)->toNode())
        ->toBe(['type' => 'text', 'props' => ['content' => 'x']])
        ->and(Text::make('x')->columnSpan(['default' => 1])->toNode())
        ->toBe(['type' => 'text', 'props' => ['content' => 'x']]);
});

it('serializes full spans', function () {
    expect(Text::make('x')->columnSpan('full')->toNode()['props']['columnSpan'])->toBe('full')
        ->and(Text::make('x')->columnSpanFull()->toNode()['props']['columnSpan'])->toBe(['default' => 'full'])
        ->and(Text::make('x')->columnSpan(['md' => 'full'])->toNode()['props']['columnSpan'])->toBe(['md' => 'full']);
});

it('rejects an out-of-vocabulary span', function (int|string|array $span) {
    Text::make('x')->columnSpan($span);
})->with([
    'zero' => [0],
    'thirteen' => [13],
    'arbitrary string' => ['wide'],
    'unknown breakpoint' => [['xs' => 2]],
])->throws(InvalidArgumentException::class);

it('resolves a columnSpan closure at serialization with the guard re-run', function () {
    expect(Text::make('x')->columnSpan(fn (): int => 2)->toNode()['props']['columnSpan'])->toBe(2)
        ->and(Text::make('x')->columnSpan(fn (): array => ['md' => 2, 'lg' => null])->toNode()['props']['columnSpan'])->toBe(['md' => 2])
        ->and(Text::make('x')->columnSpan(fn () => null)->toNode())->toBe(['type' => 'text', 'props' => ['content' => 'x']])
        ->and(Text::make('x')->columnSpan(fn (): int => 1)->toNode())->toBe(['type' => 'text', 'props' => ['content' => 'x']]);
});

it('rejects a columnSpan closure resolving outside the vocabulary', function () {
    Text::make('x')->columnSpan(fn (): int => 13)->toNode();
})->throws(InvalidArgumentException::class);

it('rejects a columnSpan closure resolving to a non-span value', function () {
    Text::make('x')->columnSpan(fn (): bool => true)->toNode();
})->throws(InvalidArgumentException::class, 'must resolve to');

it('builds a section with heading, description, and collapse flags', function () {
    $node = Section::make('Rate limiting')
        ->description('Prevent abuse')
        ->collapsed()
        ->toNode();

    expect($node)->toBe([
        'type' => 'section',
        'props' => [
            'heading' => 'Rate limiting',
            'description' => 'Prevent abuse',
            'collapsible' => true,
            'collapsed' => true,
        ],
    ]);
});

it('makes a collapsible section without starting collapsed', function () {
    expect(Section::make('Cart')->collapsible()->toNode()['props'])
        ->toBe(['heading' => 'Cart', 'collapsible' => true]);
});

it('omits false collapse flags per canonical form', function () {
    expect(Section::make('Cart')->collapsible(false)->collapsed(false)->toNode())
        ->toBe(['type' => 'section', 'props' => ['heading' => 'Cart']]);
});

it('resolves closure collapse flags at serialization', function () {
    $node = Section::make('Cart')->collapsed(fn (): bool => true)->toNode();

    expect($node['props']['collapsible'])->toBeTrue()
        ->and($node['props']['collapsed'])->toBeTrue();

    $open = Section::make('Cart')->collapsed(fn (): bool => false)->toNode();

    expect($open['props'])->toBe(['heading' => 'Cart', 'collapsible' => true]);
});

it('resolves section heading and description closures at serialization', function () {
    expect(Section::make()->heading(fn (): string => 'Late')->description(fn (): string => 'Later')->toNode()['props'])
        ->toBe(['heading' => 'Late', 'description' => 'Later']);
});

it('builds a labelled fieldset through make sugar and setter equally', function () {
    expect(Fieldset::make('Address')->toNode())->toBe(Fieldset::make()->label('Address')->toNode());
});

// hiddenLabel() reaches Fieldset through the shared HasLabel concern, but a
// fieldset's label IS the visible grouping affordance: suppressing it server
// side while the renderer keeps drawing it would put the wire and the render
// out of step.
it('rejects hiddenLabel on a fieldset, since its label is the visible grouping affordance', function () {
    Fieldset::make('Address')->hiddenLabel();
})->throws(InvalidArgumentException::class, 'grouping');

it('nests grid context containers and spans', function () {
    $node = Section::make('Layout demo')
        ->schema([
            Grid::make()
                ->schema([
                    Fieldset::make('Address')
                        ->columnSpanFull()
                        ->schema([Text::make('inner')]),
                ]),
        ])
        ->toNode();

    $grid = $node['children'][0];
    $fieldset = $grid['children'][0];

    expect($grid['type'])->toBe('grid')
        ->and($grid)->not->toHaveKey('props')
        ->and($fieldset['type'])->toBe('fieldset')
        ->and($fieldset['props'])->toBe(['label' => 'Address', 'columnSpan' => ['default' => 'full']]);
});

/**
 * The collapsible unification (ninth election verdict 8, 2026-09-08). One
 * shared concern across the three components v5 shares its own across, so the
 * three cannot drift. The per-component tests elsewhere still assert each one's
 * own behaviour; these assert the three are the SAME behaviour, which is the
 * only thing a shared trait buys and the only thing that can regress silently
 * if someone re-copies it.
 */
describe('one collapse concern across Section, Repeater and Builder', function () {
    $subjects = [
        'section' => fn (): Component => Section::make('Heading'),
        'repeater' => fn (): Component => Repeater::make('rows')->schema([TextInput::make('a')]),
        'builder' => fn (): Component => Builder::make('blocks')->blocks([Block::make('para')->schema([TextInput::make('a')])]),
    ];

    foreach ($subjects as $name => $make) {
        it("gives {$name} the same collapse contract", function () use ($make) {
            expect($make()->toNode()['props'] ?? [])->not->toHaveKey('collapsible')
                ->and($make()->collapsible()->toNode()['props']['collapsible'])->toBeTrue()
                // collapsed() IMPLIES collapsible(), which is the half a
                // re-copy would most easily lose: a region that starts closed
                // and cannot be opened is an inert control.
                ->and($make()->collapsed()->toNode()['props']['collapsible'])->toBeTrue()
                ->and($make()->collapsed()->toNode()['props']['collapsed'])->toBeTrue()
                // A declined option writes NOTHING rather than writing the
                // default, so it cannot imply collapsible on the way past.
                ->and($make()->collapsed(false)->toNode()['props'] ?? [])->not->toHaveKey('collapsible')
                ->and($make()->collapsed(false)->toNode()['props'] ?? [])->not->toHaveKey('collapsed');
        });
    }

    it('literally shares one trait rather than three copies of it', function () {
        // The suppression half of the unification: asserting behaviour alone
        // would pass just as happily on three identical copies, which is the
        // state this replaced.
        $shared = CanBeCollapsed::class;

        expect(class_uses_recursive(Section::class))->toContain($shared)
            ->and(class_uses_recursive(Repeater::class))->toContain($shared)
            ->and(class_uses_recursive(Builder::class))->toContain($shared)
            ->and(trait_exists('Oriel\Oriel\Schema\Components\Fields\Concerns\CanBeCollapsed'))->toBeFalse();
    });

    it('keeps persistCollapsed on Section alone, because only Section can honour it', function () {
        // NOT an oversight of the unification and NOT v5's shape: v5 carries
        // persistCollapsed() in the shared trait. It is held back because
        // Oriel's renderer reads persistCollapsed on OrielSection.vue alone,
        // and per-item persistence needs an across-visit item identity Oriel
        // has not got. Shipping it on the compound fields would serialise a
        // prop nothing reads. This asserts the deliberate gap so that closing
        // it is a decision rather than an accident.
        expect(method_exists(Section::class, 'persistCollapsed'))->toBeTrue()
            ->and(method_exists(Repeater::class, 'persistCollapsed'))->toBeFalse()
            ->and(method_exists(Builder::class, 'persistCollapsed'))->toBeFalse();
    });
});
