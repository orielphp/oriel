<?php

declare(strict_types=1);

use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\CheckboxList;
use Oriel\Oriel\Schema\Components\Fields\Hidden;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\RichEditor;
use Oriel\Oriel\Schema\Components\Fields\RuleBuilder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Fields\Toggle;
use Oriel\Oriel\Schema\Components\Fieldset;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Wizard;
use Oriel\Oriel\Schema\Components\Wizard\Step;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\QueryBuilder\TextConstraint;

/**
 * v5's inlineLabel() cascade: a container's setting reaches every field and entry beneath it, the
 * nearest declared setting winning, and a leaf's own setting beating any container. It resolves
 * once, at serialization, into one `inlineLabel: true` prop on the leaf; false and unresolved are
 * the same absence, so a schema that never calls it emits nothing new.
 */

/**
 * The names of every leaf in a serialized tree carrying `inlineLabel`, in document order.
 *
 * @param  array<string, mixed>  $node
 * @return list<string>
 */
function inlineLabelled(array $node): array
{
    $found = [];
    $props = $node['props'] ?? [];

    if (isset($props['inlineLabel'])) {
        $found[] = (string) ($props['name'] ?? $props['label'] ?? $node['type']);
    }

    $children = $node['children'] ?? [];

    foreach ($node['slots'] ?? [] as $slot) {
        $children = [...$children, ...$slot];
    }

    foreach ($children as $child) {
        $found = [...$found, ...inlineLabelled($child)];
    }

    return $found;
}

// --- The prop and its minimisation -------------------------------------------

it('puts inlineLabel on the wire as true and nothing else', function (): void {
    expect(TextInput::make('a')->inlineLabel()->toNode()['props']['inlineLabel'])->toBeTrue();
});

it('emits nothing for an unset, false or null setting', function (): void {
    foreach ([TextInput::make('a'), TextInput::make('a')->inlineLabel(false), TextInput::make('a')->inlineLabel(null)] as $field) {
        expect($field->toNode()['props'])->not->toHaveKey('inlineLabel');
    }

    expect(TextInput::make('a')->inlineLabel()->toNode()['props'])->toHaveKey('inlineLabel');
});

it('keeps the container itself off the wire: the prop belongs to the leaf that draws a label', function (): void {
    $node = Section::make()->inlineLabel()->schema([TextInput::make('a')])->toNode();

    expect($node)->not->toHaveKey('props')
        ->and(inlineLabelled($node))->toBe(['a']);
});

// --- The cascade -------------------------------------------------------------

it('cascades a container setting to every field beneath it', function (): void {
    $node = Form::make()->inlineLabel()->schema([
        TextInput::make('a'),
        Section::make('S')->schema([TextInput::make('b'), Toggle::make('c')]),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['a', 'b', 'c']);
});

it('leaves a schema that declares nothing exactly as before', function (): void {
    $node = Form::make()->schema([Section::make('S')->schema([TextInput::make('a')])])->toNode();

    expect(inlineLabelled($node))->toBe([]);
});

it('lets a field own false beat a container true, leaving its siblings inline', function (): void {
    $node = Section::make()->inlineLabel()->schema([
        TextInput::make('keeps'),
        TextInput::make('opts_out')->inlineLabel(false),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['keeps']);
});

it('lets a field own true beat a container false', function (): void {
    $node = Section::make()->inlineLabel(false)->schema([
        TextInput::make('stacked'),
        TextInput::make('beside')->inlineLabel(),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['beside']);
});

it('falls through a null on the field to the container', function (): void {
    $node = Section::make()->inlineLabel()->schema([TextInput::make('a')->inlineLabel(null)])->toNode();

    expect(inlineLabelled($node))->toBe(['a']);
});

it('resolves through nested containers with the nearest declaration winning', function (): void {
    $node = Form::make()->inlineLabel()->schema([
        TextInput::make('outer'),
        Section::make('Off')->inlineLabel(false)->schema([
            TextInput::make('inherits_off'),
            Grid::make()->schema([
                Fieldset::make('On again')->inlineLabel()->schema([TextInput::make('deep_on')]),
                TextInput::make('inherits_off_too'),
            ]),
        ]),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['outer', 'deep_on']);
});

it('cascades through every container that holds fields', function (): void {
    $node = Form::make()->inlineLabel()->schema([
        Flex::make([TextInput::make('flex')]),
        Tabs::make()->tabs([Tab::make('T')->schema([TextInput::make('tab')])]),
        Wizard::make()->steps([Step::make('S')->schema([TextInput::make('step')])]),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['flex', 'tab', 'step']);
});

it('reaches the item fields of a repeater under a container', function (): void {
    $node = Form::make()->inlineLabel()->schema([
        Repeater::make('rows')->defaultItems(2)->schema([TextInput::make('title')]),
    ])->toNode();

    $names = inlineLabelled($node);

    expect($names)->not->toContain('rows')
        ->and(count(array_filter($names, static fn (string $name): bool => str_ends_with($name, 'title'))))->toBeGreaterThanOrEqual(3);
});

it('lets a repeater own setting reach its items when the form declares nothing', function (): void {
    $node = Form::make()->schema([
        Repeater::make('rows')->inlineLabel()->defaultItems(1)->schema([TextInput::make('title')]),
        TextInput::make('outside'),
    ])->toNode();

    expect(inlineLabelled($node))->not->toContain('outside')
        ->and(count(array_filter(inlineLabelled($node), static fn (string $name): bool => str_ends_with($name, 'title'))))->toBeGreaterThanOrEqual(2);
});

// --- Closures ----------------------------------------------------------------

it('resolves a Closure on a container once, at serialization', function (): void {
    $calls = 0;

    $form = Section::make()->inlineLabel(function () use (&$calls): bool {
        $calls++;

        return true;
    })->schema([TextInput::make('a'), TextInput::make('b')]);

    expect(inlineLabelled($form->toNode()))->toBe(['a', 'b'])
        ->and($calls)->toBe(1);
});

it('resolves a Closure on a field, and a false Closure opts out of a true container', function (): void {
    $node = Section::make()->inlineLabel()->schema([
        TextInput::make('on')->inlineLabel(fn (): bool => true),
        TextInput::make('off')->inlineLabel(fn (): bool => false),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['on']);
});

it('treats a Closure returning null as a fall through', function (): void {
    $node = Section::make()->inlineLabel()->schema([TextInput::make('a')->inlineLabel(fn (): ?bool => null)])->toNode();

    expect(inlineLabelled($node))->toBe(['a']);
});

// --- Fields that carry the prop and fields that do not -----------------------

it('does not mark a Hidden field, which draws no label', function (): void {
    $node = Section::make()->inlineLabel()->schema([Hidden::make('token'), TextInput::make('a')])->toNode();

    expect(inlineLabelled($node))->toBe(['a']);
});

it('marks a toggle and a checkbox, leaving their inline control setting alone', function (): void {
    $node = Section::make()->inlineLabel()->schema([Toggle::make('t'), Checkbox::make('c')->inline(false)])->toNode();

    expect(inlineLabelled($node))->toBe(['t', 'c'])
        ->and($node['children'][1]['props']['inline'])->toBeFalse();
});

it('draws the label beside a checkbox list, which owns no chrome of its own to refuse it', function (): void {
    expect(CheckboxList::make('c')->options(['a' => 'A'])->inlineLabel()->toNode()['props'])->toHaveKey('inlineLabel');
});

it('omits the prop on the four containers that keep the label above their block content', function (Closure $make): void {
    $node = Section::make()->inlineLabel()->schema([$make()->inlineLabel(), TextInput::make('control')])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('inlineLabel')
        ->and($node['children'][1]['props'])->toHaveKey('inlineLabel');
})->with([
    'rich editor' => [fn (): RichEditor => RichEditor::make('rich')],
    'repeater' => [fn (): Repeater => Repeater::make('rows')->schema([TextInput::make('title')])],
    'builder' => [fn (): Builder => Builder::make('content')->blocks([Block::make('note')->schema([TextInput::make('text')])])],
    'rule builder' => [fn (): RuleBuilder => RuleBuilder::make('rules')->constraints([TextConstraint::make('name')])],
]);

// --- Entries -----------------------------------------------------------------

it('cascades an infolist setting to its entries, the entry own false winning', function (): void {
    $node = Infolist::make()->inlineLabel()->record(['a' => 1, 'b' => 2])->schema([
        TextEntry::make('a'),
        TextEntry::make('b')->inlineLabel(false),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['A'])
        ->and($node['children'][1]['props'])->not->toHaveKey('inlineLabel');
});

it('draws the label beside a repeatable entry', function (): void {
    $node = Infolist::make()->inlineLabel()->record(['rows' => [['n' => 'a']]])->schema([
        RepeatableEntry::make('rows')->schema([TextEntry::make('n')]),
    ])->toNode();

    expect($node['children'][0]['props'])->toHaveKey('inlineLabel');
});

it('cascades from a section inside an infolist to the entries in it', function (): void {
    $node = Infolist::make()->record(['a' => 1, 'b' => 2])->schema([
        Section::make('S')->inlineLabel()->schema([TextEntry::make('a')]),
        TextEntry::make('b'),
    ])->toNode();

    expect(inlineLabelled($node))->toBe(['A']);
});

// --- A subtree serialized on its own (the reactive form answer) --------------

it('seeds a subtree serialized as its own root from the ancestors that declared a setting', function (): void {
    $form = Form::make()->schema([TextInput::make('a')]);

    expect(inlineLabelled($form->toNodeWithin([Section::make()->inlineLabel()])))->toBe(['a'])
        ->and(inlineLabelled($form->toNodeWithin([Section::make()->inlineLabel(), Grid::make()->inlineLabel(false)])))->toBe([])
        ->and(inlineLabelled($form->toNodeWithin([])))->toBe([]);
});

class InlineLabelPage extends Page
{
    protected function content(): array
    {
        return [
            Section::make('Inline')->inlineLabel()->schema([
                Form::make('/ilp/form')->schema([
                    TextInput::make('name')->live(),
                    TextInput::make('revealed')->visible(fn (Get $get): bool => $get('name') === 'x'),
                    TextInput::make('stacked')->inlineLabel(false),
                ]),
            ]),
        ];
    }
}

it('keeps a section\'s setting on the fields of a reactive form answer', function (): void {
    Page::route('ilp', InlineLabelPage::class);

    $headers = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => '1',
        'X-Inertia-Partial-Component' => 'OrielPage',
        'X-Inertia-Partial-Data' => 'formScope',
    ];

    $scope = $this->post('/ilp/'.Page::REACTIVE_SEGMENT, [Page::REACTIVE_KEY => [
        'state' => ['name' => 'x'],
        'updated' => 'name',
        Page::REACTIVE_FORM_KEY => '/ilp/form',
    ]], $headers)->assertOk()->json('props.'.Page::FORM_SCOPE_PROP);

    expect(inlineLabelled($scope))->toBe(['name', 'revealed']);
});
