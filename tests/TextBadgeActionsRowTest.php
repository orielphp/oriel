<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Actions;
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Enums\Alignment;

it('serializes a badged text as the Badge > Text node Badge::make() already emits', function (): void {
    expect(Text::make('Active')->badge()->toNode())
        ->toBe(Badge::make('Active')->toNode())
        ->toBe(['type' => 'badge', 'children' => [['type' => 'text', 'props' => ['content' => 'Active']]]]);
});

it('keeps an unbadged text a plain text node, and badge(false) is the same as never calling it', function (): void {
    expect(Text::make('Active')->toNode())->toBe(['type' => 'text', 'props' => ['content' => 'Active']])
        ->and(Text::make('Active')->badge(false)->toNode())->toBe(Text::make('Active')->toNode());
});

it('colors the badge and not the label, with the primary default omitted', function (): void {
    expect(Text::make('Pending')->badge()->color('warning')->toNode())
        ->toBe(Badge::make('Pending')->color('warning')->toNode())
        ->and(Text::make('Pending')->badge()->color('primary')->toNode())->toBe(Badge::make('Pending')->toNode())
        ->and(Text::make('Pending')->color('warning')->badge()->toNode())->toBe(Badge::make('Pending')->color('warning')->toNode())
        ->and(Text::make('Pending')->color('warning')->toNode()['props'])->toBe(['content' => 'Pending', 'color' => 'warning']);
});

it('puts the icon inside the badge, on the label, with its position and size', function (): void {
    expect(Text::make('Pending')->badge()->color('warning')->icon('circle-alert')->iconPosition('after')->iconSize('xs')->toNode())
        ->toBe(Badge::make()->color('warning')->schema([
            Text::make('Pending')->icon('circle-alert')->iconPosition('after')->iconSize('xs'),
        ])->toNode());
});

it('keeps every label tuner on the label and every placement prop on the badge', function (): void {
    $node = Text::make('ORD-4821')
        ->badge()
        ->key('order')
        ->color('info')
        ->weight('bold')
        ->size('lg')
        ->fontFamily('mono')
        ->tooltip('Order reference')
        ->copyMessage('Copied')
        ->grow(false)
        ->columnOrder(['default' => 2])
        ->toNode();

    expect($node['type'])->toBe('badge')
        ->and($node['key'])->toBe('order')
        ->and($node['props'])->toBe(['color' => 'info', 'grow' => false, 'columnOrder' => ['default' => 2]])
        ->and($node['children'])->toHaveCount(1)
        ->and($node['children'][0])->toBe(['type' => 'text', 'props' => [
            'content' => 'ORD-4821',
            'weight' => 'bold',
            'size' => 'lg',
            'fontFamily' => 'mono',
            'tooltip' => 'Order reference',
            'copyable' => true,
            'copyMessage' => 'Copied',
        ]]);
});

it('emits a badge with no label when the text holds nothing to draw', function (): void {
    expect(Text::make()->badge()->color('danger')->toNode())->toBe(Badge::make()->color('danger')->toNode())
        ->and(Text::make()->badge()->icon('circle-alert')->toNode()['children'][0])->toBe(['type' => 'text', 'props' => ['icon' => 'circle-alert']]);
});

it('resolves a badge closure at serialization, and a flag that flips leaves nothing behind', function (): void {
    $badge = true;
    $text = Text::make('Active')->color('success')->badge(function () use (&$badge): bool {
        return $badge;
    });

    expect($text->toNode())->toBe(Badge::make('Active')->color('success')->toNode());

    $badge = false;

    expect($text->toNode())->toBe(Text::make('Active')->color('success')->toNode());

    $badge = true;

    expect($text->toNode())->toBe(Badge::make('Active')->color('success')->toNode());
});

it('serializes inside a container the way the equivalent badge does', function (): void {
    $placed = static fn (Text|Badge $component): array => Flex::make([Text::make('Left'), $component])->toNode();

    expect($placed(Text::make('Active')->badge()->grow(false)))->toBe($placed(Badge::make('Active')->grow(false)));
});

it('hides a badged text with its own visibility, which the badge node has no other way to carry', function (): void {
    $row = static fn (bool $visible): array => Flex::make([Text::make('Left'), Text::make('Active')->badge()->visible($visible)])->toNode();

    expect($row(true)['children'])->toHaveCount(2)
        ->and($row(true)['children'][1]['type'])->toBe('badge')
        ->and($row(false)['children'])->toHaveCount(1);
});

it('runs a global Text configuration on the text, not on the label it builds', function (): void {
    Text::configureUsing(fn (Text $text): Text => $text->color('danger'));

    try {
        expect(Text::make('x')->toNode()['props'])->toBe(['content' => 'x', 'color' => 'danger'])
            ->and(Text::make('x')->badge()->toNode())->toBe([
                'type' => 'badge',
                'props' => ['color' => 'danger'],
                'children' => [['type' => 'text', 'props' => ['content' => 'x']]],
            ]);
    } finally {
        Text::flushConfiguration();
    }
});

it('refuses a badge closure that asks for a record no schema holds, as every setter does', function (): void {
    expect(fn (): array => Text::make('x')->badge(fn (object $record): bool => true)->toNode())
        ->toThrow(TypeError::class, 'Argument #1 ($record) must be of type object, null given')
        ->and(Text::make('x')->badge(fn (): bool => true)->toNode()['type'])->toBe('badge');
});

it('serializes an actions row as a wrapping flex node whose children do not grow', function (): void {
    $node = Actions::make([Action::make('Save')->action('/save'), Action::make('Cancel')->url('/back')])->toNode();

    // v5's `.fi-ac` is `flex flex-wrap` (actions/resources/css/actions.css:5).
    expect($node['type'])->toBe('flex')
        ->and($node['props'])->toBe(['wrap' => true])
        ->and(array_column(array_column($node['children'], 'props'), 'grow'))->toBe([false, false]);
});

it('is the flex row with grow(false) written on each child and wrap, and nothing else', function (): void {
    $actions = [Action::make('Save')->action('/save'), Action::make('Cancel')->url('/back')];

    $flex = Flex::make([
        Action::make('Save')->action('/save')->grow(false),
        Action::make('Cancel')->url('/back')->grow(false),
    ])->toNode();

    expect(Actions::make($actions)->toNode())->toBe(['type' => $flex['type'], 'props' => ['wrap' => true], 'children' => $flex['children']]);
});

it('lets a plain flex row keep growing its children, as the positive control', function (): void {
    $node = Flex::make([Action::make('Save')->action('/save')])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('grow');
});

it('shares the row between the children under fullWidth()', function (): void {
    $node = Actions::make([Action::make('Save')->action('/save'), Action::make('Cancel')->url('/back')])->fullWidth()->toNode();

    // v5's `.fi-width-full` row is the one `.fi-ac` that does not wrap.
    expect($node['children'][0]['props'])->not->toHaveKey('grow')
        ->and($node)->not->toHaveKey('props')
        ->and($node['children'][1]['props'])->not->toHaveKey('grow')
        ->and(Actions::make([Action::make('Save')->action('/save')])->fullWidth(false)->toNode()['children'][0]['props']['grow'])->toBeFalse();
});

it('resolves a fullWidth closure when the row serializes, in either order with the children', function (): void {
    $full = false;
    $row = Actions::make([Action::make('Save')->action('/save')]);
    $row->fullWidth(function () use (&$full): bool {
        return $full;
    });

    expect($row->toNode()['children'][0]['props']['grow'])->toBeFalse();

    $full = true;

    expect($row->toNode()['children'][0]['props'])->not->toHaveKey('grow');

    $full = false;

    expect($row->toNode()['children'][0]['props']['grow'])->toBeFalse();

    $late = Actions::make([Action::make('Save')->action('/save')])->fullWidth();
    $late->schema([Action::make('Later')->action('/later')]);

    expect($late->toNode()['children'][0]['props'])->not->toHaveKey('grow');
});

it('keeps the grow a child declared as a closure, and an explicit grow(false)', function (): void {
    $node = Actions::make([
        Action::make('One')->action('/one')->grow(fn (): bool => true),
        Action::make('Two')->action('/two')->grow(false),
        Action::make('Three')->action('/three'),
    ])->toNode();

    expect($node['children'][0]['props'])->not->toHaveKey('grow')
        ->and($node['children'][1]['props']['grow'])->toBeFalse()
        ->and($node['children'][2]['props']['grow'])->toBeFalse();
});

it('sets grow on a group of actions too', function (): void {
    $node = Actions::make([ActionGroup::make([Action::make('Archive')->action('/archive')])->label('More')])->toNode();

    expect($node['children'][0]['type'])->toBe('action-group')
        ->and($node['children'][0]['props']['grow'])->toBeFalse();
});

it('aligns the row with the Flex vocabulary, omitting the start default', function (): void {
    $row = static fn (): Actions => Actions::make([Action::make('Save')->action('/save')]);

    expect($row()->alignment('end')->toNode()['props'])->toBe(['align' => 'end', 'wrap' => true])
        ->and($row()->alignment(Alignment::Center)->toNode()['props'])->toBe(['align' => 'center', 'wrap' => true])
        ->and($row()->alignment('start')->toNode()['props'])->toBe(['wrap' => true])
        ->and($row()->verticalAlignment('center')->toNode()['props'])->toBe(['verticalAlignment' => 'center', 'wrap' => true])
        ->and($row()->sticky()->toNode()['props'])->toBe(['sticky' => true, 'wrap' => true])
        ->and(fn (): Actions => $row()->alignment('justify'))->toThrow(InvalidArgumentException::class, 'cannot be "justify"');
});

it('refuses an empty actions row by name', function (): void {
    expect(fn (): Actions => Actions::make([]))
        ->toThrow(InvalidArgumentException::class, 'An actions row needs at least one child; pass its actions to Actions::make().')
        ->and(fn (): Flex => Flex::make([]))
        ->toThrow(InvalidArgumentException::class, 'A flex row needs at least one child; pass its components to Flex::make().')
        ->and(Actions::make([Action::make('Save')->action('/save')]))->toBeInstanceOf(Flex::class);
});

it('reads the children of an actions row for a closure that asks for a record', function (): void {
    $row = Actions::make([Action::make('Save')->action('/save')])->fullWidth(fn (): bool => true);

    expect($row->readsRecord())->toBeFalse()
        ->and(Actions::make([Action::make('Save')->action('/save')])->fullWidth(fn (object $record): bool => true)->readsRecord())->toBeTrue();
});
