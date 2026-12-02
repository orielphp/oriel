<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ColorColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

function colourCell(ColorColumn $column, array $record = ['_key' => '1', 'name' => 'Slate', 'hex' => '#0f172a']): mixed
{
    $node = Table::make('palette')
        ->columns([TextColumn::make('name'), $column])
        ->records([$record])
        ->toNode();

    return $node['props']['rows'][0][$column->key];
}

it('emits a color type discriminator', function () {
    expect(ColorColumn::make('hex')->type)->toBe('color')
        ->and(ColorColumn::make('hex')->toArray()['type'])->toBe('color');
});

it('always emits a structured cell carrying the value and an accessible name', function () {
    // A bare colour string could not carry its own name, which is exactly the v5
    // defect this column exists to avoid, so the cell is never a scalar.
    expect(colourCell(ColorColumn::make('hex')))->toBe(['value' => '#0f172a', 'label' => '#0f172a']);
});

it('names the swatch with the colour value when the author sets no alt', function () {
    expect(colourCell(ColorColumn::make('hex'))['label'])->toBe('#0f172a');
});

it('names the swatch per record through alt', function () {
    $column = ColorColumn::make('hex')
        ->alt(fn (mixed $state, array $record): string => $record['name'].', '.$state);

    expect(colourCell($column)['label'])->toBe('Slate, #0f172a');
});

it('names the swatch with a static alt for every row', function () {
    expect(colourCell(ColorColumn::make('hex')->alt('Brand colour'))['label'])->toBe('Brand colour');
});

it('falls back to the colour value when an alt closure resolves to nothing', function () {
    // An empty name is the one outcome this column must never produce, so a
    // closure returning null falls back rather than emitting an unnamed swatch.
    expect(colourCell(ColorColumn::make('hex')->alt(fn (): ?string => null))['label'])->toBe('#0f172a');
});

it('emits an empty value and name for an absent colour', function () {
    // An absent colour has no name to give. The cell stays structured so the
    // shape never varies by row, and the renderer paints no swatch for an empty
    // value rather than a black one.
    expect(colourCell(ColorColumn::make('hex'), ['_key' => '1', 'name' => 'Nothing', 'hex' => null]))
        ->toBe(['value' => '', 'label' => '']);
});

it('omits the copy flags until copyable is set', function () {
    expect(ColorColumn::make('hex')->toArray())->not->toHaveKey('copyable')
        ->and(ColorColumn::make('hex')->toArray())->not->toHaveKey('copyMessage');
});

it('emits the copy flag and its message', function () {
    $column = ColorColumn::make('hex')->copyable()->copyMessage('Copied the hex')->toArray();

    expect($column['copyable'])->toBeTrue()
        ->and($column['copyMessage'])->toBe('Copied the hex');
});

it('emits the clipboard chrome only for a table carrying a copyable column', function () {
    $plain = Table::make('palette')
        ->columns([TextColumn::make('name'), ColorColumn::make('hex')])
        ->records([['_key' => '1', 'name' => 'Slate', 'hex' => '#0f172a']])
        ->toNode();

    $copyable = Table::make('palette')
        ->columns([TextColumn::make('name'), ColorColumn::make('hex')->copyable()])
        ->records([['_key' => '1', 'name' => 'Slate', 'hex' => '#0f172a']])
        ->toNode();

    expect($plain['props']['translations'])->not->toHaveKey('copy')
        ->and($copyable['props']['translations']['copy'])->toBe('Copy :label')
        ->and($copyable['props']['translations']['copyFailed'])->toBe('Could not copy to the clipboard.');
});

it('stays record-link eligible, since a swatch inside an anchor is valid HTML', function () {
    // Only interactive columns are excluded from carrying the row anchor. A plain swatch is not
    // interactive, so it stays eligible, as an image or icon does.
    expect(ColorColumn::make('hex')->isRecordLinkEligible())->toBeTrue();
});

it('stops being record-link eligible once it is copyable', function () {
    // A copyable swatch IS interactive: it is a click target, and putting one
    // inside the row's navigating anchor makes both unusable.
    expect(ColorColumn::make('hex')->copyable()->isRecordLinkEligible())->toBeFalse();
});

it('refuses a copyable swatch that also links or acts, in either order', function () {
    expect(fn () => ColorColumn::make('hex')->copyable()->url('/palette/{key}'))
        ->toThrow(InvalidArgumentException::class, 'already the cell\'s click target')
        ->and(fn () => ColorColumn::make('hex')->url('/palette/{key}')->copyable())
        ->toThrow(InvalidArgumentException::class, 'already the cell\'s click target');
});

it('reads copyability as a resolved value, so copyable(false) keeps the anchor', function () {
    // The one rule consults isCopyableDisplay(), which resolves the flag rather
    // than asking whether the type COULD copy. A swatch explicitly turned off is
    // as inert as a plain one, and it may still carry the row anchor and a url.
    expect(ColorColumn::make('hex')->copyable(false)->isRecordLinkEligible())->toBeTrue()
        ->and(ColorColumn::make('hex')->copyable(false)->url('/palette/{key}')->hasCellUrl())->toBeTrue();
});

it('falls back to the colour value when alt() is an empty string, static or from a closure', function () {
    expect(colourCell(ColorColumn::make('hex')->alt(''))['label'])->toBe('#0f172a')
        ->and(colourCell(ColorColumn::make('hex')->alt(fn (): string => ''))['label'])->toBe('#0f172a');
});
