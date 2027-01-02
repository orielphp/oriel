<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Columns\ToggleColumn;

it('carries a verbatim css width and omits it when unset', function () {
    expect(TextColumn::make('title')->width('12rem')->toArray()['width'])->toBe('12rem')
        ->and(TextColumn::make('title')->toArray())->not->toHaveKey('width')
        ->and(TextColumn::make('title')->width(null)->toArray())->not->toHaveKey('width');
});

it('wraps the heading only when asked, and independently of the cell', function () {
    expect(TextColumn::make('title')->wrapHeader()->toArray()['wrapHeader'])->toBeTrue()
        ->and(TextColumn::make('title')->toArray())->not->toHaveKey('wrapHeader')
        // The cell's own wrap() is a different key and does not imply the heading's, v5's split.
        ->and(TextColumn::make('title')->wrap()->toArray())->not->toHaveKey('wrapHeader')
        ->and(TextColumn::make('title')->wrapHeader()->toArray())->not->toHaveKey('wrap');
});

it('marks a row header and a sticky column only when asked, each on its own', function () {
    $plain = TextColumn::make('title')->toArray();

    expect(TextColumn::make('title')->rowHeader()->toArray())->toBe([...$plain, 'rowHeader' => true])
        ->and(TextColumn::make('title')->sticky()->toArray())->toBe([...$plain, 'sticky' => true])
        ->and(TextColumn::make('title')->rowHeader(false)->sticky(fn (): bool => false)->toArray())->toBe($plain)
        ->and(ToggleColumn::make('title')->rowHeader(fn (): bool => true)->sticky()->toArray())
        ->toMatchArray(['rowHeader' => true, 'sticky' => true]);
});

it('carries a heading tooltip beside the cell tooltip rather than instead of it', function () {
    $column = TextColumn::make('title')
        ->tooltip('The value')
        ->headerTooltip('What this column means')
        ->toArray();

    expect($column['tooltip'])->toBe('The value')
        ->and($column['headerTooltip'])->toBe('What this column means')
        ->and(TextColumn::make('title')->toArray())->not->toHaveKey('headerTooltip');
});

it('resolves a closure heading tooltip and width at serialization', function () {
    $column = TextColumn::make('title')
        ->width(fn (): string => '8rem')
        ->headerTooltip(fn (): string => 'Resolved')
        ->toArray();

    expect($column['width'])->toBe('8rem')
        ->and($column['headerTooltip'])->toBe('Resolved');
});

it('omits the cross axis at its center default and carries the other two', function () {
    expect(TextColumn::make('title')->verticallyAlignCenter()->toArray())->not->toHaveKey('verticalAlignment')
        ->and(TextColumn::make('title')->toArray())->not->toHaveKey('verticalAlignment')
        ->and(TextColumn::make('title')->verticallyAlignStart()->toArray()['verticalAlignment'])->toBe('start')
        ->and(TextColumn::make('title')->verticallyAlignEnd()->toArray()['verticalAlignment'])->toBe('end');
});

it('folds the writing-direction aliases onto the logical cross-axis cases', function () {
    // FlexVocabulary already folds left/right for the main axis; the cross axis reaches the same
    // normaliser, so both authorings serialize identically and a right-to-left document gets the
    // logical name.
    expect(TextColumn::make('title')->verticalAlignment('left')->toArray()['verticalAlignment'])->toBe('start')
        ->and(TextColumn::make('title')->verticalAlignment('right')->toArray()['verticalAlignment'])->toBe('end');
});

it('refuses a cross-axis value outside the vocabulary', function () {
    TextColumn::make('title')->verticalAlignment('between');
})->throws(InvalidArgumentException::class);

it('takes the cell click away, and the row anchor with it', function () {
    expect(TextColumn::make('title')->disabledClick()->toArray()['disabledClick'])->toBeTrue()
        ->and(TextColumn::make('title')->toArray())->not->toHaveKey('disabledClick')
        // The wire flag and the eligibility answer are the same fact, which is why v5 reads its
        // own flag on the record url as well as the column's.
        ->and(TextColumn::make('title')->disabledClick()->isRecordLinkEligible())->toBeFalse()
        // POSITIVE CONTROL: the same column is eligible without the flag, so
        // the assertion above cannot pass on a column that was never eligible.
        ->and(TextColumn::make('title')->isRecordLinkEligible())->toBeTrue();
});

it('leaves the other four disqualifiers exactly as they were', function () {
    expect(TextColumn::make('title')->url('/records/{key}')->isRecordLinkEligible())->toBeFalse()
        ->and(TextColumn::make('title')->copyable()->isRecordLinkEligible())->toBeFalse()
        ->and(ToggleColumn::make('done')->isRecordLinkEligible())->toBeFalse();
});

it('resolves a closure click opt-out', function () {
    expect(TextColumn::make('title')->disabledClick(fn (): bool => true)->toArray()['disabledClick'])->toBeTrue()
        ->and(TextColumn::make('title')->disabledClick(fn (): bool => false)->toArray())->not->toHaveKey('disabledClick');
});
