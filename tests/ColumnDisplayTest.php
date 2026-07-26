<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Alignment;

// ADR-0024 D4: TextColumn decorations.

it('omits alignment when start and carries center or end on the column', function () {
    expect(TextColumn::make('n')->alignStart()->toArray())->not->toHaveKey('align')
        ->and(TextColumn::make('n')->alignCenter()->toArray()['align'])->toBe('center')
        ->and(TextColumn::make('n')->alignEnd()->toArray()['align'])->toBe('end');
});

it('rejects an unknown alignment at construction', function () {
    TextColumn::make('n')->alignment('middle');
})->throws(InvalidArgumentException::class, 'alignment');

// ADR-0016 amendment M3: the Alignment enum. A typed member and the tolerant
// bare string normalise to the same backed value on the wire, so the enum is a
// convenience layer and the fixtures stay byte identical.
it('accepts the Alignment enum and emits its backed string', function () {
    expect(TextColumn::make('n')->alignment(Alignment::Center)->toArray()['align'])->toBe('center')
        ->and(TextColumn::make('n')->alignment(Alignment::Start)->toArray())->not->toHaveKey('align');
});

it('normalises a bare alignment string and the enum to the identical wire', function () {
    expect(TextColumn::make('n')->alignment('end')->toArray())
        ->toBe(TextColumn::make('n')->alignment(Alignment::End)->toArray());
});

it('carries a Filament alignment member beyond the rendered three on the wire (tolerant runtime)', function () {
    expect(TextColumn::make('n')->alignment(Alignment::Justify)->toArray()['align'])->toBe('justify');
});

// ADR-0016 amendment M2: the retired getter methods are now public-read state,
// written only through the fluent setters (asymmetric visibility / a computed
// get hook), so a read is a property access and the setter stays the sole
// mutation path.
it('exposes the column read surface as public-read state', function () {
    $column = TextColumn::make('email')->sortable()->searchable();

    expect($column->key)->toBe('email')
        ->and($column->sortable)->toBeTrue()
        ->and($column->searchable)->toBeTrue()
        ->and($column->type)->toBe('text')
        ->and(IconColumn::make('on')->type)->toBe('icon')
        ->and(ImageColumn::make('pic')->type)->toBe('image');
});

it('carries wrap and limit on the column and keeps cells scalar', function () {
    $column = TextColumn::make('email')->wrap()->limit(30);

    expect($column->toArray())->toMatchArray(['wrap' => true, 'limit' => 30])
        ->and($column->serializeCell('ada@example.com'))->toBe('ada@example.com');
});

it('carries a static badge and color on the column, cells staying scalar', function () {
    $column = TextColumn::make('role')->badge()->color('gray');

    expect($column->toArray())->toMatchArray(['badge' => true, 'color' => 'gray'])
        ->and($column->serializeCell('Member'))->toBe('Member');
});

it('turns a closure color into a structured cell and carries no column color', function () {
    $column = TextColumn::make('role')->badge()
        ->color(fn (mixed $state): string => $state === 'Owner' ? 'success' : 'gray');

    expect($column->toArray())->toHaveKey('badge')->not->toHaveKey('color')
        ->and($column->serializeCell('Owner'))->toBe(['value' => 'Owner', 'color' => 'success'])
        ->and($column->serializeCell('Member'))->toBe(['value' => 'Member', 'color' => 'gray']);
});

it('rides a static tooltip on the column and a closure tooltip on the cell', function () {
    $static = TextColumn::make('n')->tooltip('Hi');
    $dynamic = TextColumn::make('n')->tooltip(fn (mixed $state): string => "full: {$state}");

    expect($static->toArray()['tooltip'])->toBe('Hi')
        ->and($static->serializeCell('x'))->toBe('x')
        ->and($dynamic->toArray())->not->toHaveKey('tooltip')
        ->and($dynamic->serializeCell('x'))->toBe(['value' => 'x', 'tooltip' => 'full: x']);
});

it('omits a null-resolved decoration, leaving a scalar cell', function () {
    expect(TextColumn::make('n')->color(fn (): ?string => null)->serializeCell('x'))->toBe('x');
});

// ADR-0024 D5: IconColumn.

it('maps a boolean state to an icon, color, and accessible label', function () {
    $column = IconColumn::make('subscribed');

    expect($column->type)->toBe('icon')
        ->and($column->toArray())->toMatchArray(['key' => 'subscribed', 'type' => 'icon'])
        ->and($column->serializeCell(true))->toBe(['icon' => 'circle-check', 'color' => 'success', 'label' => 'Yes'])
        ->and($column->serializeCell(false))->toBe(['icon' => 'circle-x', 'color' => 'danger', 'label' => 'No']);
});

it('honors overridden boolean icons and colors', function () {
    $column = IconColumn::make('active')
        ->trueIcon('check')->falseIcon('x')->trueColor('primary')->falseColor('gray');

    expect($column->serializeCell(true))->toMatchArray(['icon' => 'check', 'color' => 'primary'])
        ->and($column->serializeCell(false))->toMatchArray(['icon' => 'x', 'color' => 'gray']);
});

it('resolves an icon and color from the row state in by-state mode', function () {
    $column = IconColumn::make('status')
        ->icon(fn (mixed $state): string => $state === 'ok' ? 'circle-check' : 'circle-alert')
        ->color(fn (mixed $state): string => $state === 'ok' ? 'success' : 'warning');

    expect($column->serializeCell('ok'))->toBe(['icon' => 'circle-check', 'color' => 'success', 'label' => 'ok'])
        ->and($column->serializeCell('bad'))->toBe(['icon' => 'circle-alert', 'color' => 'warning', 'label' => 'bad']);
});

it('carries icon size on the column when set', function () {
    expect(IconColumn::make('s')->size('lg')->toArray()['size'])->toBe('lg');
});

// ADR-0024 D5: ImageColumn.

it('emits a structured value and alt cell, alt defaulting to the label', function () {
    $column = ImageColumn::make('avatar')->label('Avatar');

    expect($column->type)->toBe('image')
        ->and($column->serializeCell('/a.png'))->toBe(['value' => '/a.png', 'alt' => 'Avatar']);
});

it('defaults the image alt to the derived label when there is no label', function () {
    // ADR-0024 D5 says the alt falls back to the LABEL, and getLabel() always
    // derives one, so an unlabelled column reads "Avatar", never the raw key.
    expect(ImageColumn::make('avatar')->serializeCell('/a.png'))->toBe(['value' => '/a.png', 'alt' => 'Avatar'])
        ->and(ImageColumn::make('avatar_url')->serializeCell('/a.png'))->toBe(['value' => '/a.png', 'alt' => 'Avatar url']);
});

it('resolves a per-record alt and carries circular on the column', function () {
    $column = ImageColumn::make('avatar')->circular()
        ->alt(fn (array $record): mixed => $record['name']);

    expect($column->toArray())->toMatchArray(['type' => 'image', 'circular' => true])
        ->and($column->serializeCell('/a.png', ['name' => 'Ada']))->toBe(['value' => '/a.png', 'alt' => 'Ada']);
});

it('falls back to the label when the alt closure yields nothing usable', function () {
    expect(ImageColumn::make('avatar')->label('Avatar')->alt(fn (): ?string => null)->serializeCell('/a.png')['alt'])
        ->toBe('Avatar');
});

// ADR-0024 D2: the row security whitelist survives structured cells.

it('never leaks an undeclared attribute through a structured cell', function () {
    $node = Table::make('users')
        ->columns([
            TextColumn::make('role')->badge()->color(fn (mixed $state): string => 'gray'),
            IconColumn::make('subscribed'),
        ])
        ->records([['_key' => '7', 'role' => 'Member', 'subscribed' => true, 'secret' => 'do-not-leak']])
        ->toNode();

    $row = $node['props']['rows'][0];

    expect(array_keys($row))->toBe(['_key', 'role', 'subscribed'])
        ->and($row)->not->toHaveKey('secret')
        ->and($row['role'])->toBe(['value' => 'Member', 'color' => 'gray'])
        ->and($row['subscribed'])->toMatchArray(['icon' => 'circle-check']);
});
