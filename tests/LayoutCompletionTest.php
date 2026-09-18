<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;

/*
 * ADR-0032: tabs, flex, the order and start vocabulary, and the section's
 * persisted collapse with its new named regions.
 */

it('emits a tabs node with tab children keyed from their labels', function () {
    $node = Tabs::make('Account settings')
        ->tabs([
            Tab::make('Profile')->schema([Text::make('Name')]),
            Tab::make('Danger zone')->schema([Text::make('Delete')]),
        ])
        ->toNode();

    expect($node['type'])->toBe('tabs')
        ->and($node['props']['label'])->toBe('Account settings')
        ->and($node['children'][0]['type'])->toBe('tab')
        ->and($node['children'][0]['key'])->toBe('profile')
        ->and($node['children'][1]['key'])->toBe('danger-zone');
});

it('keeps an authored key rather than deriving one from the label', function () {
    $node = Tabs::make()
        ->tabs([Tab::make('Profile')->key('identity')->schema([Text::make('Name')])])
        ->toNode();

    expect($node['children'][0]['key'])->toBe('identity');
});

it('leaves a label-less tab unkeyed, since there is nothing to derive from', function () {
    $node = Tabs::make()
        ->tabs([Tab::make()->schema([Text::make('Name')])])
        ->toNode();

    expect($node['children'][0])->not->toHaveKey('key');
});

it('rejects a tabs child that is not a tab', function () {
    Tabs::make()->tabs([Section::make('Not a tab')]);
})->throws(InvalidArgumentException::class, 'accepts only Tab children');

it('always emits the tab error-marker chrome, since errors are unknowable at serialization', function () {
    $node = Tabs::make()->tabs([Tab::make('One')->schema([Text::make('x')])])->toNode();

    expect($node['props']['translations'])->toBe(['hasErrors' => 'Contains errors']);
});

it('omits every tabs prop that equals its wire default', function () {
    $node = Tabs::make()
        ->activeTab(1)
        ->contained()
        ->vertical(false)
        ->scrollable()
        ->tabs([Tab::make('One')->schema([Text::make('x')])])
        ->toNode();

    expect(array_keys($node['props']))->toBe(['translations']);
});

it('emits the non-default tabs presentation flags', function () {
    $node = Tabs::make()
        ->activeTab(3)
        ->contained(false)
        ->vertical()
        ->scrollable(false)
        ->tabs([Tab::make('One')->schema([Text::make('x')])])
        ->toNode();

    expect($node['props'])->toMatchArray([
        'activeTab' => 3,
        'contained' => false,
        'vertical' => true,
        'scrollable' => false,
    ]);
});

it('rejects a non-positional activeTab', function () {
    Tabs::make()->activeTab(0);
})->throws(InvalidArgumentException::class, '1-indexed position');

it('emits the tab query-string key on the persistence opt-in', function () {
    $default = Tabs::make()->persistTabInQueryString()->tabs([Tab::make('One')->schema([Text::make('x')])])->toNode();
    $named = Tabs::make()->persistTabInQueryString('section')->tabs([Tab::make('One')->schema([Text::make('x')])])->toNode();

    expect($default['props']['tabQueryStringKey'])->toBe('tab')
        ->and($named['props']['tabQueryStringKey'])->toBe('section');
});

it('rejects an empty tab query-string parameter name', function () {
    Tabs::make()->persistTabInQueryString('');
})->throws(InvalidArgumentException::class, 'cannot be empty');

// hiddenLabel() reaches Tabs through the shared HasLabel concern, but a tabs
// container's label IS the tablist's visible grouping affordance: suppressing
// it server side while the renderer keeps drawing it would put the wire and
// the render out of step.
it('rejects hiddenLabel on a tabs container, since its label is the visible grouping affordance', function () {
    Tabs::make('Account settings')->hiddenLabel();
})->throws(InvalidArgumentException::class, 'grouping');

// A tab's label is its ONLY accessible name in the renderer today. Tab does
// carry icon(), unlike Action, but the renderer does not yet read hiddenLabel
// to render an icon-only tab, so this stays refused until it does.
it('rejects hiddenLabel on a tab, since the renderer does not read the flag to render an icon-only tab', function () {
    Tab::make('Profile')->hiddenLabel();
})->throws(InvalidArgumentException::class, 'icon');

it('containerises the tab badge so a colour never travels without its badge', function () {
    $decorated = Tab::make('Notifications')->badge(3)->badgeColor('warning')->badgeIcon('bell')->toNode();
    $bare = Tab::make('Notifications')->badgeColor('warning')->toNode();

    expect((array) $decorated['props']['badge'])->toBe(['label' => '3', 'color' => 'warning', 'icon' => 'bell'])
        ->and($bare['props'])->not->toHaveKey('badge');
});

it('omits a primary badge colour and casts a numeric badge to a string', function () {
    $node = Tab::make('Notifications')->badge(12.0)->badgeColor('primary')->toNode();

    expect((array) $node['props']['badge'])->toBe(['label' => '12']);
});

it('rejects an unknown tab icon position', function () {
    Tab::make('One')->iconPosition('above');
})->throws(InvalidArgumentException::class, 'must be "before" or "after"');

it('nests tabs over a grid over fields', function () {
    $node = Tabs::make()
        ->tabs([
            Tab::make('Identity')->schema([
                Grid::make(['md' => 12])->schema([
                    TextInput::make('first_name')->columnSpan(['md' => 6]),
                ]),
            ]),
        ])
        ->toNode();

    expect($node['children'][0]['children'][0]['type'])->toBe('grid')
        ->and($node['children'][0]['children'][0]['children'][0]['props']['columnSpan'])->toBe(['md' => 6]);
});

it('emits a flex node with its breakpoint and alignment', function () {
    $node = Flex::make([Text::make('Left'), Text::make('Right')])
        ->from('md')
        ->align('between')
        ->verticalAlignment('center')
        ->toNode();

    expect($node['type'])->toBe('flex')
        ->and($node['props'])->toBe([
            'from' => 'md',
            'align' => 'between',
            'verticalAlignment' => 'center',
        ]);
});

it('omits the flex props that equal their wire defaults', function () {
    $node = Flex::make([Text::make('Left')])
        ->from('default')
        ->align('start')
        ->verticalAlignment('start')
        ->toNode();

    expect($node)->not->toHaveKey('props');
});

it('folds the writing-direction alignment aliases onto the logical cases', function () {
    $left = Flex::make([Text::make('x')])->align('left')->toNode();
    $right = Flex::make([Text::make('x')])->align('right')->toNode();

    expect($left)->not->toHaveKey('props')
        ->and($right['props']['align'])->toBe('end');
});

it('rejects justify as a flex alignment, a text treatment rather than a distribution', function () {
    Flex::make([Text::make('x')])->align('justify');
})->throws(InvalidArgumentException::class, 'text treatment');

it('rejects an unknown flex vertical alignment', function () {
    Flex::make([Text::make('x')])->verticalAlignment('baseline');
})->throws(InvalidArgumentException::class, 'Unknown flex vertical alignment');

it('rejects a from breakpoint outside the vocabulary', function () {
    Flex::make([Text::make('x')])->from('xs');
})->throws(InvalidArgumentException::class, 'Unknown from breakpoint');

it('rejects an empty flex row', function () {
    Flex::make([]);
})->throws(InvalidArgumentException::class, 'needs at least one child');

it('emits grow only when a child opts out', function () {
    $node = Flex::make([
        Text::make('Grows'),
        Text::make('Fixed')->grow(false),
    ])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('grow')
        ->and($node['children'][1]['props']['grow'])->toBeFalse();
});

it('minimises a bare order and start to the lg shorthand with no implicit base', function () {
    $node = Text::make('x')->columnOrder(['lg' => 3])->columnStart(['lg' => 2])->toNode();

    expect($node['props']['columnOrder'])->toBe(3)
        ->and($node['props']['columnStart'])->toBe(2);
});

it('keeps a default entry on order and start, which have no implicit base to drop', function () {
    $node = Text::make('x')->columnOrder(['default' => 1, 'md' => 3])->toNode();

    expect($node['props']['columnOrder'])->toBe(['default' => 1, 'md' => 3]);
});

it('accepts the named and negative order and start values', function () {
    $node = Text::make('x')
        ->columnOrder(['default' => 'last', 'md' => -2])
        ->columnStart(['default' => 'auto', 'md' => -3])
        ->toNode();

    expect($node['props']['columnOrder'])->toBe(['default' => 'last', 'md' => -2])
        ->and($node['props']['columnStart'])->toBe(['default' => 'auto', 'md' => -3]);
});

it('orders breakpoint entries mobile-first regardless of authored order', function () {
    $node = Text::make('x')->columnOrder(['xl' => 4, 'sm' => 2, 'md' => 3])->toNode();

    expect(array_keys($node['props']['columnOrder']))->toBe(['sm', 'md', 'xl']);
});

it('drops a null breakpoint entry as unset', function () {
    $node = Text::make('x')->columnOrder(['md' => null, 'xl' => 2])->toNode();

    expect($node['props']['columnOrder'])->toBe(['xl' => 2]);
});

it('rejects an out-of-range order', function () {
    Text::make('x')->columnOrder(13);
})->throws(InvalidArgumentException::class, 'columnOrder value must be an integer');

it('rejects a zero order, which an omitted order already means', function () {
    Text::make('x')->columnOrder(0);
})->throws(InvalidArgumentException::class, 'columnOrder value must be an integer');

it('rejects an out-of-range negative start', function () {
    Text::make('x')->columnStart(-13);
})->throws(InvalidArgumentException::class, 'columnStart value must be an integer');

it('rejects an order keyword that belongs to start', function () {
    Text::make('x')->columnOrder('auto');
})->throws(InvalidArgumentException::class, 'columnOrder value must be an integer');

it('rejects an unknown order breakpoint', function () {
    Text::make('x')->columnOrder(['xs' => 2]);
})->throws(InvalidArgumentException::class, 'Unknown columnOrder breakpoint');

it('rejects an empty order breakpoint array', function () {
    Text::make('x')->columnOrder([]);
})->throws(InvalidArgumentException::class, 'must set at least one value');

it('guards an order closure against the vocabulary once it resolves', function () {
    Stack::make()->schema([Text::make('x')->columnOrder(fn (): int => 99)])->toNode();
})->throws(InvalidArgumentException::class, 'columnOrder value must be an integer');

it('omits an order closure that resolves null', function () {
    $node = Stack::make()->schema([Text::make('x')->columnOrder(fn (): ?int => null)])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('columnOrder');
});

it('resolves an order and a start closure at serialization', function () {
    $node = Stack::make()
        ->schema([Text::make('x')->columnOrder(fn (): int => 2)->columnStart(fn (): string => 'auto')])
        ->toNode();

    expect($node['children'][0]['props']['columnOrder'])->toBe(2)
        ->and($node['children'][0]['props']['columnStart'])->toBe('auto');
});

it('emits persistCollapsed and implies collapsible', function () {
    $node = Section::make('About')->persistCollapsed()->schema([Text::make('x')])->toNode();

    expect($node['props']['collapsible'])->toBeTrue()
        ->and($node['props']['persistCollapsed'])->toBeTrue()
        ->and($node['props'])->not->toHaveKey('collapsed');
});

it('omits persistCollapsed when it is declared false', function () {
    $node = Section::make('About')->persistCollapsed(false)->schema([Text::make('x')])->toNode();

    expect($node['props'])->not->toHaveKey('persistCollapsed')
        ->and($node['props'])->not->toHaveKey('collapsible');
});

it('serialises the section footer and aside as named regions', function () {
    $node = Section::make('Team member')
        ->aside([Text::make('Applies at next sign-in.')])
        ->footer([Text::make('Last edited by Ada.')])
        ->schema([Text::make('Content')])
        ->toNode();

    expect(array_keys($node['slots']))->toBe(['aside', 'footer'])
        ->and($node['slots']['aside'][0]['props']['content'])->toBe('Applies at next sign-in.')
        ->and($node['slots']['footer'][0]['props']['content'])->toBe('Last edited by Ada.')
        ->and($node['children'][0]['props']['content'])->toBe('Content');
});

it('omits an empty footer or aside region entirely', function () {
    $node = Section::make('Team member')->aside([])->footer([])->schema([Text::make('Content')])->toNode();

    expect($node)->not->toHaveKey('slots');
});

// ADR-0082: sticky() on a Flex, which is where the dissolved Actions node's one
// real residue landed. The member is omitted at its default, so every Flex
// shipped before this record is byte identical.
it('keeps a flex row in view only when asked', function () {
    expect(Flex::make([Text::make('One')])->toNode()['props'] ?? [])->not->toHaveKey('sticky')
        ->and(Flex::make([Text::make('One')])->sticky()->toNode()['props']['sticky'])->toBeTrue()
        ->and(Flex::make([Text::make('One')])->sticky(false)->toNode()['props'] ?? [])->not->toHaveKey('sticky');
});

it('resolves a closure sticky at serialization', function () {
    expect(Flex::make([Text::make('One')])->sticky(fn (): bool => true)->toNode()['props']['sticky'])->toBeTrue();
});

it('has no fullWidth to call on a flex, because growing is already the default', function () {
    // REFUSED rather than missing (ADR-0082): v5's fullWidth() ON state is
    // Oriel's default (CanGrow, every child grows) and its OFF state is
    // grow(false) per child, so a container-level setter would re-spell a
    // shipped per-child concern at the wrong scope and the opposite polarity.
    expect(method_exists(Flex::class, 'fullWidth'))->toBeFalse()
        // POSITIVE CONTROL: the concern that covers it IS reachable from a
        // child, so this is a deliberate absence rather than a missing feature.
        ->and(method_exists(Text::class, 'grow'))->toBeTrue();
});
