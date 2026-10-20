<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\EmptyState;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

it('omits every chrome member at its default', function () {
    $node = Section::make('Delivery')->toNode();

    expect($node['props'])->toBe(['heading' => 'Delivery'])
        ->and($node)->not->toHaveKey('slots');
});

it('writes the icon family only when the author set it', function () {
    $bare = Section::make('Delivery')
        ->icon(null)
        ->iconColor(null)
        ->iconSize(null)
        ->toNode();

    expect($bare['props'])->toBe(['heading' => 'Delivery']);

    $set = Section::make('Delivery')
        ->icon('info')
        ->iconColor('danger')
        ->iconSize('xl')
        ->toNode();

    expect($set['props'])->toBe([
        'heading' => 'Delivery',
        'icon' => 'info',
        'iconColor' => 'danger',
        'iconSize' => 'xl',
    ]);
});

it('writes contained only when it is false, because true is the default', function () {
    expect(Section::make('Delivery')->contained()->toNode()['props'])
        ->toBe(['heading' => 'Delivery'])
        ->and(Section::make('Delivery')->contained(false)->toNode()['props'])
        ->toBe(['heading' => 'Delivery', 'contained' => false]);
});

it('lets a literal contained(true) and collapsed(false) undo an earlier call', function () {
    expect(Section::make('Delivery')->contained(false)->contained(true)->toNode()['props'])->not->toHaveKey('contained')
        ->and(Section::make('Delivery')->collapsed()->toNode()['props']['collapsed'])->toBeTrue()
        ->and(Section::make('Delivery')->collapsed()->collapsed(false)->toNode()['props'])->not->toHaveKey('collapsed');
});

it('resolves a closure chrome flag before deciding whether to omit it', function () {
    expect(Section::make('Delivery')->compact(fn (): bool => false)->toNode()['props'])
        ->toBe(['heading' => 'Delivery'])
        ->and(Section::make('Delivery')->compact(fn (): bool => true)->toNode()['props'])
        ->toBe(['heading' => 'Delivery', 'compact' => true])
        ->and(Section::make('Delivery')->contained(fn (): bool => false)->toNode()['props'])
        ->toBe(['heading' => 'Delivery', 'contained' => false]);
});

it('writes one after-header region from both of v5s names for it', function () {
    $fromActions = Section::make('Delivery')->headerActions([Action::make('Edit')])->toNode();
    $fromSlot = Section::make('Delivery')->afterHeader([Action::make('Edit')])->toNode();

    expect($fromActions['slots'])->toHaveKey('after-header')
        ->and($fromActions)->toBe($fromSlot);
});

it('lets the last of the two after-header setters win, as v5s own setUp does', function () {
    $node = Section::make('Delivery')
        ->headerActions([Action::make('Edit')])
        ->afterHeader([Text::make('Updated just now')])
        ->toNode();

    expect($node['slots']['after-header'])->toHaveCount(1)
        ->and($node['slots']['after-header'][0]['type'])->toBe('text');
});

/**
 * The composition `footerActions()` plus `footerActionsAlignment()` emits (see
 * ApiReviewPagesTest), still open to an author: `footer()` holding an aligned
 * Flex. The assertion is the composition; the control beside it is the bare
 * footer, so a green here cannot mean the slot is simply swallowing whatever it
 * is handed.
 */
it('expresses v5s footer actions as an aligned flex inside the shipped footer', function () {
    $aligned = Section::make('Delivery')
        ->footer([Flex::make([Action::make('Save')->grow(false)])->align('end')])
        ->toNode();

    // The `grow` key is the composition's load-bearing half rather than a
    // flourish: a flex item grows by default, so without it the lone action
    // fills the row and `align('end')` has no free space to work in.
    expect($aligned['slots']['footer'][0])->toBe([
        'type' => 'flex',
        'props' => ['align' => 'end'],
        'children' => [
            ['type' => 'action', 'props' => ['label' => 'Save', 'grow' => false]],
        ],
    ]);

    $control = Section::make('Delivery')->footer([Action::make('Save')])->toNode();

    expect($control['slots']['footer'][0])
        ->toBe(['type' => 'action', 'props' => ['label' => 'Save']]);
});

it('refuses an empty state with no heading, because its icon says nothing', function () {
    expect(fn (): EmptyState => EmptyState::make())
        ->toThrow(InvalidArgumentException::class, 'An empty state needs a heading');

    // The control: the same call with one is an ordinary node.
    expect(EmptyState::make('No invoices yet')->toNode())
        ->toBe(['type' => 'empty-state', 'props' => ['heading' => 'No invoices yet']]);
});

it('shares the container chrome with the section rather than redeclaring it', function () {
    $shared = ['icon', 'iconColor', 'iconSize', 'compact', 'contained'];

    foreach ($shared as $member) {
        expect(method_exists(EmptyState::class, $member))->toBeTrue("EmptyState is missing {$member}")
            ->and(method_exists(Section::class, $member))->toBeTrue("Section is missing {$member}");
    }

    // The chrome resolves identically on both, which is the point of building
    // it once: same calls, same wire keys.
    $emptyState = EmptyState::make('None')->icon('inbox')->iconColor('info')->compact()->contained(false)->toNode();
    $section = Section::make('None')->icon('inbox')->iconColor('info')->compact()->contained(false)->toNode();

    expect(array_diff_key($emptyState['props'], ['heading' => null]))
        ->toBe(array_diff_key($section['props'], ['heading' => null]));
});
