<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Builder\Block;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * The chrome both compound fields draw around their expanded items, in one shared concern because
 * v5 declares every member of it twice.
 *
 * Cites are v5.7.6 (`e220b31`). `truncateItemLabel()` and `itemHeaders()` are Repeater names whose
 * Builder equivalents are `truncateBlockLabel()` and `blockHeaders()`, so each capability is a
 * pair of setters.
 */
function chromeRepeater(): Repeater
{
    return Repeater::make('items')->schema([TextInput::make('title')]);
}

function chromeBuilder(): Builder
{
    return Builder::make('content')->blocks([Block::make('heading')->schema([TextInput::make('text')])]);
}

describe('the label truncation pair', function (): void {
    it('omits itself at its true default, so an untuned field stays byte identical', function (): void {
        // The default is v5's and it is also what both renderers already did
        // unconditionally, so ON must not reach the wire at all.
        expect(chromeRepeater()->truncateItemLabel()->toNode()['props'])->not->toHaveKey('truncateLabel')
            ->and(chromeBuilder()->truncateBlockLabel()->toNode()['props'])->not->toHaveKey('truncateLabel');
    });

    it('emits the false case, which is the only new one', function (): void {
        expect(chromeRepeater()->truncateItemLabel(false)->toNode()['props']['truncateLabel'])->toBeFalse()
            ->and(chromeBuilder()->truncateBlockLabel(false)->toNode()['props']['truncateLabel'])->toBeFalse();
    });

    it('resolves a closure, and still omits when that closure returns the default', function (): void {
        expect(chromeRepeater()->truncateItemLabel(fn (): bool => false)->toNode()['props']['truncateLabel'])->toBeFalse()
            ->and(chromeRepeater()->truncateItemLabel(fn (): bool => true)->toNode()['props'])->not->toHaveKey('truncateLabel');
    });

    it('keeps each field to v5 own name, so the pair is not interchangeable', function (): void {
        // The author-facing name is Filament's, and Filament spells this differently per field. A
        // shared method would be tidier and wrong.
        expect(method_exists(Repeater::class, 'truncateItemLabel'))->toBeTrue()
            ->and(method_exists(Repeater::class, 'truncateBlockLabel'))->toBeFalse()
            ->and(method_exists(Builder::class, 'truncateBlockLabel'))->toBeTrue()
            ->and(method_exists(Builder::class, 'truncateItemLabel'))->toBeFalse();
    });
});

describe('the item header pair', function (): void {
    it('omits itself at its true default and emits the false case', function (): void {
        expect(chromeRepeater()->toNode()['props'])->not->toHaveKey('itemHeaders')
            ->and(chromeRepeater()->itemHeaders(false)->toNode()['props']['itemHeaders'])->toBeFalse()
            ->and(chromeBuilder()->blockHeaders(false)->toNode()['props']['itemHeaders'])->toBeFalse();
    });

    it('refuses a header-less item beside a control the header is the only place to draw', function (): void {
        // v5 ships NO guard here: itemHeaders(false) beside reorderable() leaves a
        // repeater whose reorder state exists in Alpine and whose handle is never
        // drawn (`Repeater.php:1641` AND-gates the whole header block away).
        // Refusing is the deliberate divergence.
        foreach (['reorderable', 'collapsible', 'cloneable'] as $control) {
            expect(fn (): array => chromeRepeater()->itemHeaders(false)->{$control}()->toNode())
                ->toThrow(InvalidArgumentException::class, 'unreachable');
        }

        expect(fn (): array => chromeBuilder()->blockHeaders(false)->reorderable()->toNode())
            ->toThrow(InvalidArgumentException::class, 'blockHeaders(false)');
    });

    it('refuses whichever order the two calls arrive in, and reports every offender', function (): void {
        expect(fn (): array => chromeRepeater()->reorderable()->cloneable()->itemHeaders(false)->toNode())
            ->toThrow(InvalidArgumentException::class, 'reorderable() and cloneable()');
    });

    // A closure is often a permission check, so refusing on its result would throw only for the
    // readers it enables. It is followed instead: the control it turns on is not drawn.
    it('hides a control a CLOSURE turns on, where a plain one is refused', function (): void {
        $props = chromeRepeater()->itemHeaders(false)->reorderable(fn (): bool => true)->cloneable(fn (): bool => true)->toNode()['props'];

        expect($props['reorderable'])->toBeFalse()
            ->and($props)->not->toHaveKey('cloneable');

        expect(fn (): array => chromeRepeater()->itemHeaders(fn (): bool => false)->reorderable()->toNode())->not->toThrow(InvalidArgumentException::class);
    });

    it('allows a header-less item whose controls are all off, including one a closure turned off', function (): void {
        // The positive control the refusals need: the combination that IS legal
        // still serializes, so the guard is not simply refusing everything.
        expect(chromeRepeater()->itemHeaders(false)->reorderable(fn (): bool => false)->toNode()['props']['itemHeaders'])
            ->toBeFalse();

        // And the coherent use the docs name: a fixed-length list.
        expect(chromeRepeater()->itemHeaders(false)->minItems(3)->maxItems(3)->defaultItems(3)->toNode()['props']['itemHeaders'])
            ->toBeFalse();
    });
});

describe('the add action alignment', function (): void {
    it('lives on both fields, from one concern', function (): void {
        expect(chromeRepeater()->addActionAlignment(Alignment::Center)->toNode()['props']['addActionAlignment'])->toBe('center')
            ->and(chromeBuilder()->addActionAlignment(Alignment::End)->toNode()['props']['addActionAlignment'])->toBe('end');
    });

    it('accepts a bare string as well as the enum, and normalises the pairs v5 treats alike', function (): void {
        // v5's block-picker placement maps Start and Left to one placement and End and Right to
        // another, so they are one intent and canonical form says one wire value.
        expect(chromeRepeater()->addActionAlignment('right')->toNode()['props']['addActionAlignment'])->toBe('end')
            ->and(chromeRepeater()->addActionAlignment(Alignment::Left)->toNode()['props'])->not->toHaveKey('addActionAlignment')
            ->and(chromeRepeater()->addActionAlignment('start')->toNode()['props'])->not->toHaveKey('addActionAlignment');
    });

    it('refuses the two members that describe several controls rather than one', function (): void {
        // v5 accepts its whole seven-case enum here and emits a class for it. A single button
        // cannot be justified or spaced between, so the prop would be inert.
        foreach ([Alignment::Justify, Alignment::Between] as $alignment) {
            expect(fn (): Repeater => chromeRepeater()->addActionAlignment($alignment))
                ->toThrow(InvalidArgumentException::class, 'it is one control');
        }
    });

    it('refuses a string outside the vocabulary', function (): void {
        expect(fn (): Repeater => chromeRepeater()->addActionAlignment('middle'))
            ->toThrow(InvalidArgumentException::class, 'Unknown add action alignment');
    });
});

it('leaves an untuned field byte identical, so every default above is genuinely omitted', function (): void {
    // The whole-node control: none of the five members may widen the wire for a
    // field that declared none of them.
    expect(array_keys(chromeRepeater()->toNode()['props']))
        ->toBe(['name', 'addActionLabel', 'translations'])
        ->and(array_keys(chromeBuilder()->toNode()['props']))
        ->toBe(['name', 'addActionLabel', 'translations']);
});

/**
 * Both are Builder only, and the asymmetry is v5's. On a Builder `$hasBlockLabels` initialises
 * true (`forms/src/Components/Builder.php:59` at v5.8.4) and a Block always has a label, so
 * `blockNumbers()` draws by default. On a Repeater the number renders only inside `if
 * (filled($itemLabel))` (`Repeater.php:1685,1693`) and `itemLabel` initialises to null, so v5's
 * `itemNumbers()` is inert until an unrelated setter is called.
 */
describe('the block heading pair', function (): void {
    it('omits both at their v5 defaults, so an untuned builder stays byte identical', function (): void {
        $props = chromeBuilder()->blockLabels()->blockNumbers()->toNode()['props'];

        expect($props)->not->toHaveKey('blockLabels')
            ->and($props)->not->toHaveKey('blockNumbers');
    });

    it('emits the false case of each, which is the only new one', function (): void {
        expect(chromeBuilder()->blockLabels(false)->toNode()['props']['blockLabels'])->toBeFalse()
            ->and(chromeBuilder()->blockNumbers(false)->toNode()['props']['blockNumbers'])->toBeFalse();
    });

    // The Repeater deliberately gets neither, which is what stops this looking
    // like an oversight later.
    it('puts neither on the repeater, because v5 gates its equivalent on a setter Oriel has not got', function (): void {
        expect(method_exists(Repeater::class, 'blockLabels'))->toBeFalse()
            ->and(method_exists(Repeater::class, 'blockNumbers'))->toBeFalse()
            ->and(method_exists(Builder::class, 'blockLabels'))->toBeTrue()
            ->and(method_exists(Builder::class, 'blockNumbers'))->toBeTrue();
    });
});

/**
 * v5's `addBetweenAction()`. It is opt-in here where v5 draws it whenever the builder is addable,
 * and it gates its own word, so a builder that never asked for the affordance carries nothing new.
 */
describe('the between-item pickers', function (): void {
    it('stays off by default, so an untuned builder is byte identical', function (): void {
        $props = chromeBuilder()->toNode()['props'];

        expect($props)->not->toHaveKey('addBetween')
            ->and($props['translations'])->not->toHaveKey('add_between');
    });

    it('emits the flag and its word together, because neither is useful alone', function (): void {
        $props = chromeBuilder()->addBetweenAction()->toNode()['props'];

        // The positive control for the suppression above: the same builder, with
        // the affordance asked for, carries both. So the absence is the FLAG
        // rather than a chrome bag that never had the key.
        expect($props['addBetween'])->toBeTrue()
            ->and($props['translations']['add_between'])->toBe('Add a block after block :position');
    });

    it('names the block it sits under, which is where it goes past v5', function (): void {
        $word = chromeBuilder()->addBetweenAction()->toNode()['props']['translations']['add_between'];

        // v5 names every between-slot with ONE shared string and leaves DOM order
        // to disambiguate them. The placeholder is what makes Oriel's N triggers
        // distinguishable, and it is the same vocabulary the reorder, collapse,
        // clone and remove controls on the row above already use.
        expect($word)->toContain(':position');
    });

    it('refuses v5\'s action-modifying closure by name, and takes a condition closure', function (): void {
        $message = 'Builder::make(\'content\')->addBetweenAction() takes a condition, not v5\'s closure that modifies an Action: the renderer draws the insert triggers itself, so there is no action to hand it. Pass true, false or a closure returning a boolean.';

        expect(fn () => chromeBuilder()->addBetweenAction(fn (Action $action): Action => $action->label('Insert')))
            ->toThrow(InvalidArgumentException::class, $message)
            ->and(fn () => chromeBuilder()->addBetweenAction(fn ($action) => $action))
            ->toThrow(InvalidArgumentException::class, $message)
            ->and(chromeBuilder()->addBetweenAction(fn (): bool => true)->toNode()['props']['addBetween'])->toBeTrue();
    });

    it('is builder only, because a repeater has one block type and no picker', function (): void {
        expect(method_exists(Builder::class, 'addBetweenAction'))->toBeTrue()
            ->and(method_exists(Repeater::class, 'addBetweenAction'))->toBeFalse();
    });
});
