<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Columns\Summarizers\Sum;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Entries\RepeatableEntry\TableColumn;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\TextSize;

/**
 * ADR-0049, the display long tail. The shared-concern placement is covered by
 * TextColumnEntryParityTest; this file covers what each tuner DOES, and every
 * construction-time refusal the D7 omission list elected.
 */

// ---- D1: the relative-time locus ----

it('renders since() as v5 wording and carries the instant for the client', function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00+00:00');

    $cell = TextColumn::make('created_at')->since()->serializeCell('2026-07-31T09:30:00+00:00');

    expect($cell)->toBe([
        'value' => '2 hours ago',
        'since' => '2026-07-31T09:30:00+00:00',
    ]);
});

it('leaves a cell scalar when the formatter is not since()', function (): void {
    // The positive control for the assertion above: `since` is absent here
    // because the formatter is date(), not because the key stopped being emitted.
    expect(TextColumn::make('due_date')->date()->serializeCell('2026-09-15T00:00:00+00:00'))
        ->toBe('Sep 15, 2026');
});

it('omits the instant when the state is not a moment at all', function (): void {
    expect(TextColumn::make('created_at')->since()->serializeCell(null))->toBeNull();
});

// ---- The timezone fix (D7): v5 applies it to three of four formatters ----

it('applies the timezone to date, time and dateTime alike', function (): void {
    $moment = '2026-07-31T23:30:00+00:00';

    expect(TextColumn::make('at')->timezone('Australia/Sydney')->date()->serializeCell($moment))->toBe('Aug 1, 2026')
        ->and(TextColumn::make('at')->timezone('Australia/Sydney')->time()->serializeCell($moment))->toBe('09:30')
        ->and(TextColumn::make('at')->timezone('Australia/Sydney')->dateTime()->serializeCell($moment))->toBe('Aug 1, 2026 09:30');
});

// ---- The *Tooltip() family ----

it('pairs an absolute value with a relative tooltip', function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00+00:00');

    expect(TextColumn::make('due')->date()->sinceTooltip()->serializeCell('2026-08-01T00:00:00+00:00'))
        ->toBe(['value' => 'Aug 1, 2026', 'tooltip' => '12 hours from now']);
});

it('pairs a relative value with an absolute tooltip', function (): void {
    Carbon::setTestNow('2026-07-31T12:00:00+00:00');

    expect(TextColumn::make('created')->since()->dateTimeTooltip()->serializeCell('2026-07-31T09:30:00+00:00'))
        ->toBe([
            'value' => '2 hours ago',
            'tooltip' => 'Jul 31, 2026 09:30',
            'since' => '2026-07-31T09:30:00+00:00',
        ]);
});

// ---- D2: the money() locus ----

it('formats money server side so the wire carries only the string', function (): void {
    expect(TextColumn::make('budget')->money('EUR')->serializeCell(1234.5))->toBe('€1,234.50');
});

it('divides a minor-unit column before formatting, as v5 does', function (): void {
    expect(TextColumn::make('budget')->money('USD', divideBy: 100)->serializeCell(125050))->toBe('$1,250.50');
});

it('passes a non-numeric state through money() untouched', function (): void {
    expect(TextColumn::make('budget')->money()->serializeCell('n/a'))->toBe('n/a');
});

it('keeps money() and the summarizer agreeing on argument order', function (): void {
    // ADR-0049 D8(a): the summarizer's third argument is the locale on both, so
    // one reading cannot mean two things.
    $summary = Sum::make()->money('EUR', 0, 'de');

    expect((new ReflectionMethod($summary, 'money'))->getParameters()[2]->getName())
        ->toBe((new ReflectionMethod(TextColumn::make('x'), 'money'))->getParameters()[2]->getName());
});

// ---- weight / size / icon ----

it('accepts a weight and a size as an enum or its string', function (): void {
    expect(TextColumn::make('n')->weight(FontWeight::Bold)->toArray()['weight'])->toBe('bold')
        ->and(TextColumn::make('n')->weight('semibold')->toArray()['weight'])->toBe('semibold')
        ->and(TextColumn::make('n')->size(TextSize::Large)->toArray()['size'])->toBe('lg')
        ->and(TextColumn::make('n')->size('base')->toArray()['size'])->toBe('md');
});

it('refuses a weight or a size outside the vocabulary', function (): void {
    expect(fn () => TextColumn::make('n')->weight('chunky'))
        ->toThrow(InvalidArgumentException::class, 'must be one of')
        ->and(fn () => TextColumn::make('n')->size('enormous'))
        ->toThrow(InvalidArgumentException::class, 'must be one of');
});

it('omits the default icon position and emits the other one', function (): void {
    expect(TextColumn::make('e')->icon('mail')->toArray())->not->toHaveKey('iconPosition')
        ->and(TextColumn::make('e')->icon('mail')->iconPosition(IconPosition::After)->toArray()['iconPosition'])->toBe('after');
});

it('resolves a per-record icon and its own colour independently of the text colour', function (): void {
    $cell = TextColumn::make('status')
        ->color('gray')
        ->icon(fn (mixed $state): string => $state === 'done' ? 'check' : 'clock')
        ->iconColor(fn (mixed $state): string => $state === 'done' ? 'success' : 'warning')
        ->serializeCell('done');

    expect($cell)->toBe(['value' => 'done', 'icon' => 'check', 'iconColor' => 'success']);
});

// ---- words() / limit() ----

it('keeps the full value on the wire and states the truncation', function (): void {
    $column = TextColumn::make('summary')->words(3);

    expect($column->toArray()['words'])->toBe(3)
        ->and($column->serializeCell('one two three four five'))->toBe('one two three four five');
});

it('refuses limit() and words() together', function (): void {
    expect(fn () => TextColumn::make('s')->limit(20)->words(3))
        ->toThrow(InvalidArgumentException::class, 'truncates by characters or by words, not both')
        ->and(fn () => TextEntry::make('s')->words(3)->limit(20))
        ->toThrow(InvalidArgumentException::class, 'truncates by characters or by words, not both');
});

// ---- copyable() ----

it('refuses a copyable text column that is also a link', function (): void {
    expect(fn () => TextColumn::make('email')->copyable()->url('/x'))
        ->toThrow(InvalidArgumentException::class, 'is copyable and also sets url()');
});

it('drops row-link eligibility for a copyable text column', function (): void {
    expect(TextColumn::make('email')->copyable()->isRecordLinkEligible())->toBeFalse()
        ->and(TextColumn::make('email')->isRecordLinkEligible())->toBeTrue();
});

// ---- D5: stacked images ----

it('serializes a stacked list with the overflow counted server side', function (): void {
    $cell = ImageColumn::make('avatars')
        ->label('Members')
        ->stacked()
        ->limit(2)
        ->limitedRemainingText()
        ->serializeCell(['/a.png', '/b.png', '/c.png', '/d.png']);

    expect($cell)->toBe([
        'images' => [
            ['value' => '/a.png', 'alt' => 'Members'],
            ['value' => '/b.png', 'alt' => 'Members'],
        ],
        'overflow' => 2,
    ]);
});

it('withholds the overflow count until limitedRemainingText asks for it', function (): void {
    // The positive control sits beside the suppression: the count is absent
    // because the flag is off, not because counting broke.
    $silent = ImageColumn::make('a')->stacked()->limit(2)->serializeCell(['/a.png', '/b.png', '/c.png']);
    $counted = ImageColumn::make('a')->stacked()->limit(2)->limitedRemainingText()->serializeCell(['/a.png', '/b.png', '/c.png']);

    expect($silent)->not->toHaveKey('overflow')
        ->and($silent['images'])->toHaveCount(2)
        ->and($counted['overflow'])->toBe(1);
});

it('states the stacked geometry defaults on the wire', function (): void {
    $props = ImageColumn::make('a')->stacked()->toArray();

    expect($props['overlap'])->toBe(2)->and($props['ring'])->toBe(2);
});

it('emits no stacked geometry for an unstacked image', function (): void {
    expect(ImageColumn::make('a')->toArray())->not->toHaveKey('overlap');
});

it('refuses overlap or ring without stacked, which v5 silently ignores', function (): void {
    expect(fn () => ImageColumn::make('a')->overlap(3))
        ->toThrow(InvalidArgumentException::class, 'without stacked()')
        ->and(fn () => ImageColumn::make('a')->ring(2))
        ->toThrow(InvalidArgumentException::class, 'without stacked()');
});

it('refuses a ring or overlap the renderer has no class for', function (): void {
    expect(fn () => ImageColumn::make('a')->stacked()->ring(3))
        ->toThrow(InvalidArgumentException::class, 'must be one of 0, 1, 2, 4')
        ->and(fn () => ImageColumn::make('a')->stacked()->overlap(9))
        ->toThrow(InvalidArgumentException::class, 'must be one of 1, 2, 3, 4, 5, 6, 7, 8');
});

// ---- D8(b): the repeatable item layout ----

it('omits the contained default and emits only the opt-out', function (): void {
    $contained = RepeatableEntry::make('items')->schema([TextEntry::make('a')]);
    $contained->record(['items' => [['a' => 1]]]);

    $plain = RepeatableEntry::make('items')->contained(false)->schema([TextEntry::make('a')]);
    $plain->record(['items' => [['a' => 1]]]);

    expect($contained->toNode()['props'])->not->toHaveKey('contained')
        ->and($plain->toNode()['props']['contained'])->toBeFalse();
});

it('omits a single-column grid and emits a wider one', function (): void {
    $one = RepeatableEntry::make('items')->grid(1)->schema([TextEntry::make('a')]);
    $one->record(['items' => [['a' => 1]]]);

    $two = RepeatableEntry::make('items')->grid(2)->schema([TextEntry::make('a')]);
    $two->record(['items' => [['a' => 1]]]);

    expect($one->toNode()['props'])->not->toHaveKey('grid')
        ->and($two->toNode()['props']['grid'])->toBe(2);
});

it('refuses an item layout alongside table(), which v5 accepts and discards', function (): void {
    expect(fn () => RepeatableEntry::make('i')->table([TableColumn::make('A')])->grid(2))
        ->toThrow(InvalidArgumentException::class, 'table() replaces the item layout entirely')
        ->and(fn () => RepeatableEntry::make('i')->contained(false)->table([TableColumn::make('A')]))
        ->toThrow(InvalidArgumentException::class, 'table() replaces the item layout entirely');
});
