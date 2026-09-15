<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Fields\Checkbox;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Entries\TextEntry;

/**
 * ADR-0081. The shared field frame's server half: the ten extra-content
 * positions a field offers, the eight an entry offers, and the hint family.
 *
 * What these assert is the WIRE, since the frame itself is renderer-side. The
 * two things a server test can hold that a renderer test cannot are the
 * MINIMISATION (a field declaring none of this emits none of it) and the
 * ASYMMETRY between a field's ten positions and an entry's eight, which is
 * v5's own and is the reason the positions are split across two traits.
 */

// --- The positions ---------------------------------------------------------

it('emits a declared position as a named slot carrying whole nodes', function () {
    $node = TextInput::make('vat')->afterLabel([Badge::make('EU only')])->toNode();

    expect($node['slots'])->toHaveKey('after-label')
        ->and($node['slots']['after-label'][0]['type'])->toBe('badge');
});

it('offers a field all ten of v5 positions, under v5 own names', function () {
    // v5 declares ten position constants on Field.php:47-65 at v5.8.1. The
    // point of asserting all ten in one place is that a trait split across two
    // files could silently drop one, and a per-position test would not notice
    // which of the ten was missing.
    $field = TextInput::make('vat')
        ->aboveLabel([Text::make('above-label')])
        ->belowLabel([Text::make('below-label')])
        ->beforeLabel([Text::make('before-label')])
        ->afterLabel([Text::make('after-label')])
        ->aboveContent([Text::make('above-content')])
        ->belowContent([Text::make('below-content')])
        ->beforeContent([Text::make('before-content')])
        ->afterContent([Text::make('after-content')])
        ->aboveErrorMessage([Text::make('above-error-message')])
        ->belowErrorMessage([Text::make('below-error-message')]);

    $slots = $field->toNode()['slots'];

    expect(array_keys($slots))->toHaveCount(10);

    // Each slot carries the node meant for it, not merely SOME node: a trait
    // whose setters all wrote one key would pass a count assertion.
    foreach ($slots as $position => $nodes) {
        expect($nodes[0]['props']['content'])->toBe($position);
    }
});

it('offers an entry the same eight and NOT the two error-message positions', function () {
    // The asymmetry is v5's own (Entry.php:40-54 declares eight) and it is a
    // capability question rather than an oversight: an entry displays a
    // resolved value and has no error message for content to sit around.
    $entry = TextEntry::make('vat')
        ->aboveLabel([Text::make('above-label')])
        ->belowLabel([Text::make('below-label')])
        ->beforeLabel([Text::make('before-label')])
        ->afterLabel([Text::make('after-label')])
        ->aboveContent([Text::make('above-content')])
        ->belowContent([Text::make('below-content')])
        ->beforeContent([Text::make('before-content')])
        ->afterContent([Text::make('after-content')]);

    $node = Infolist::make()->schema([$entry])->record(['vat' => 'GB123'])->toNode()['children'][0];

    expect(array_keys($node['slots']))->toHaveCount(8);

    expect(method_exists($entry, 'aboveErrorMessage'))->toBeFalse()
        ->and(method_exists($entry, 'belowErrorMessage'))->toBeFalse()
        // The positive control the suppression needs: the eight it DOES have
        // are reachable by the same test, so the two absences are absences
        // rather than a misspelled method name finding nothing.
        ->and(method_exists($entry, 'aboveLabel'))->toBeTrue()
        ->and(method_exists($entry, 'afterLabel'))->toBeTrue();
});

it('emits no slots key at all for a field declaring no extra content', function () {
    // ADR-0002 minimisation. This is the assertion that keeps ten new setters
    // from costing every existing field a byte.
    expect(TextInput::make('vat')->label('VAT')->toNode())->not->toHaveKey('slots');
});

// --- The hint family -------------------------------------------------------

it('carries the hint as props rather than as composed child nodes', function () {
    // The deliberate divergence (ADR-0081): v5 setUpHint() pushes Text and Icon
    // components into its own afterLabel() slot, so its hint IS the
    // extra-content mechanism. Oriel has that mechanism but no Icon NODE, so
    // the hint travels as props and the slot stays the general door. Asserted
    // rather than commented, because the two channels are easy to conflate and
    // a future session reading only v5 would "fix" this into a node list.
    $node = TextInput::make('vat')
        ->hint('Optional')
        ->hintIcon('circle-question-mark', 'We use this on invoices only.')
        ->hintColor('warning')
        ->toNode();

    expect($node['props']['hint'])->toBe('Optional')
        ->and($node['props']['hintIcon'])->toBe('circle-question-mark')
        ->and($node['props']['hintIconTooltip'])->toBe('We use this on invoices only.')
        ->and($node['props']['hintColor'])->toBe('warning')
        ->and($node)->not->toHaveKey('slots');
});

it('leaves the tooltip out when an icon is declared without one', function () {
    $node = TextInput::make('vat')->hintIcon('circle-question-mark')->toNode();

    expect($node['props'])->toHaveKey('hintIcon')
        ->and($node['props'])->not->toHaveKey('hintIconTooltip');
});

it('emits no hint keys for a field that declares none', function () {
    $props = TextInput::make('vat')->label('VAT')->toNode()['props'];

    expect($props)->not->toHaveKey('hint')
        ->and($props)->not->toHaveKey('hintIcon')
        ->and($props)->not->toHaveKey('hintIconTooltip')
        ->and($props)->not->toHaveKey('hintColor')
        // The positive control: the same node DOES carry the props it declared,
        // so the four absences are not a node that failed to serialize at all.
        ->and($props['label'])->toBe('VAT');
});

it('gives every field type the hint family, not only the text input', function () {
    // The family lives on the Field base, so a field type added later inherits
    // it. Checkbox is the check because it is the one structurally different
    // shape in the renderer (its control paints before its label), and a
    // hint that only reached the ordinary shape would be the kind of gap the
    // renderer's own frame exists to prevent.
    $node = Checkbox::make('terms')->hintIcon('circle-question-mark', 'Why we ask')->toNode();

    expect($node['props']['hintIcon'])->toBe('circle-question-mark')
        ->and($node['props']['hintIconTooltip'])->toBe('Why we ask');
});

// --- Slot naming -----------------------------------------------------------

it('names every position in the kebab-case the protocol schema constrains', function () {
    // Component::slot() refuses anything else, so this is really asserting that
    // the ten camelCase METHOD names (which follow v5, per standing rule 1) map
    // to the ten kebab-case WIRE names the protocol requires, without either
    // vocabulary leaking into the other.
    $slots = TextInput::make('vat')
        ->aboveErrorMessage([Text::make('x')])
        ->belowErrorMessage([Text::make('y')])
        ->toNode()['slots'];

    expect(array_keys($slots))->toBe(['above-error-message', 'below-error-message']);
});
