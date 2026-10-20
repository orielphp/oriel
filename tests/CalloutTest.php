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
 * `status()` takes the four names v5 gives an icon, a colour and an announcement, and refuses the
 * rest: v5 accepts any string and draws a bare callout, which hides a typo. The four-status case
 * above is the positive control.
 */
it('refuses a status outside the four, naming them and pointing error at danger', function () {
    expect(fn (): Callout => Callout::make('Heads up')->status('error'))
        ->toThrow(InvalidArgumentException::class, 'Unknown callout status "error"; expected one of danger, info, success, warning. There is no "error" alias; use "danger".')
        ->and(fn (): Callout => Callout::make('Heads up')->status('notice'))
        ->toThrow(InvalidArgumentException::class, 'Unknown callout status "notice"; expected one of danger, info, success, warning.');
});

it('refuses a status closure that resolves outside the four, once it resolves', function () {
    $callout = Callout::make('Heads up')->status(fn (): string => 'error');

    expect(fn (): array => $callout->toNode())
        ->toThrow(InvalidArgumentException::class, 'Unknown callout status "error"')
        ->and(Callout::make('Heads up')->status(fn (): string => 'warning')->toNode()['props'])
        ->toMatchArray(['status' => 'warning', 'icon' => 'circle-alert', 'statusLabel' => 'Warning'])
        ->and(Callout::make('Heads up')->status(fn (): ?string => null)->toNode()['props'])
        ->toBe(['heading' => 'Heads up']);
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

it('lets an explicit gray beat a status colour, as v5 does', function () {
    expect(Callout::make('Heads up')->warning()->color('gray')->toNode()['props'])->not->toHaveKey('color')
        ->and(Callout::make('Heads up')->warning()->toNode()['props']['color'])->toBe('warning');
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
