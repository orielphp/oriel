<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Callout;
use Oriel\Oriel\Schema\Components\Flex;

it('resolves a named status into a colour, an icon and an announcement', function (string $method, string $status, string $icon, string $label) {
    $props = Callout::make('Heads up')->{$method}()->toNode()['props'];

    expect($props)->toBe([
        'heading' => 'Heads up',
        'status' => $status,
        'color' => $status,
        'icon' => $icon,
        'statusLabel' => $label,
    ]);
})->with([
    ['danger', 'danger', 'circle-x', 'Error'],
    ['info', 'info', 'info', 'Information'],
    ['success', 'success', 'circle-check', 'Success'],
    ['warning', 'warning', 'circle-alert', 'Warning'],
]);

/**
 * The elected shape: `status()` takes any string. A status outside v5's four
 * colours the surface and resolves neither a default icon nor an
 * announcement, which is v5's own behaviour — its `getIcon()` match falls
 * through, and it drops a label it has no translation for rather than reading
 * out a raw key. The four-status case above is this one's positive control.
 */
it('accepts a status outside the four and resolves no icon or announcement for it', function () {
    expect(Callout::make('Heads up')->status('error')->toNode()['props'])->toBe([
        'heading' => 'Heads up',
        'status' => 'error',
        'color' => 'error',
    ]);
});

it('ships no error alias, so the consumer name reaches the wire unchanged', function () {
    expect(method_exists(Callout::class, 'error'))->toBeFalse();
});

it('lets an explicit colour and an explicit icon beat the ones a status implies', function () {
    $props = Callout::make('Heads up')
        ->warning()
        ->color('info')
        ->icon('octagon-x')
        ->toNode()['props'];

    expect($props['color'])->toBe('info')
        ->and($props['icon'])->toBe('octagon-x')
        // The announcement still follows the STATUS, because that is what it
        // announces; recolouring a warning does not make it an information.
        ->and($props['statusLabel'])->toBe('Warning');
});

it('omits the colour at its gray default, which is v5s default rather than primary', function () {
    expect(Callout::make('Heads up')->color('gray')->toNode()['props'])
        ->toBe(['heading' => 'Heads up'])
        ->and(Callout::make('Heads up')->color('primary')->toNode()['props'])
        ->toBe(['heading' => 'Heads up', 'color' => 'primary']);
});

it('writes one footer region from both of v5s names for it', function () {
    $fromActions = Callout::make('Heads up')->actions([Action::make('Fix')])->toNode();
    $fromFooter = Callout::make('Heads up')->footer([Action::make('Fix')])->toNode();

    expect($fromActions)->toBe($fromFooter)
        ->and($fromActions['slots'])->toHaveKey('footer');
});

it('writes one controls region from both of v5s names for it', function () {
    $fromActions = Callout::make('Heads up')->controlActions([Action::make('Dismiss')])->toNode();
    $fromSlot = Callout::make('Heads up')->controls([Action::make('Dismiss')])->toNode();

    expect($fromActions)->toBe($fromSlot)
        ->and($fromActions['slots'])->toHaveKey('controls');
});

it('expresses v5s footer action alignment as an aligned flex, as the section does', function () {
    $node = Callout::make('Heads up')
        ->actions([Flex::make([Action::make('Fix')])->align('end')])
        ->toNode();

    expect($node['slots']['footer'][0]['props'])->toBe(['align' => 'end']);
});

it('carries no chrome at all when nothing is set', function () {
    expect(Callout::make('Heads up')->toNode())->toBe([
        'type' => 'callout',
        'props' => ['heading' => 'Heads up'],
    ]);
});
