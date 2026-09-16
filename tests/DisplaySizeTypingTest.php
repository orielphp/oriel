<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\IconColumn;
use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Concerns\Display\HasIconDisplay;
use Oriel\Oriel\Schema\Concerns\Display\HasImageDisplay;
use Oriel\Oriel\Schema\Entries\IconEntry;
use Oriel\Oriel\Schema\Entries\ImageEntry;
use Oriel\Oriel\Schema\Enums\IconSize;

/**
 * THE TRUTH ASSERTIONS for the five-surface size typing (2026-09-16).
 *
 * The defect class is silent falsehood, and both halves of this member were
 * instances of it in different ways, so both are asserted in the shape that
 * would have caught the original rather than in the shape that describes the
 * fix.
 *
 * The ICON half was accepted-and-ignored. `size(?string)` took anything,
 * serialized it, and the renderer drew every icon cell at a hard-coded `size-4`
 * without reading the prop at all — so `->size('lg')` and `->size('nonsense')`
 * were indistinguishable, and both did nothing.
 *
 * The IMAGE half was accepted-and-misdrawn. Three tokens were honoured and every
 * other value silently drew medium, with no refusal on the server and not even
 * the dev warning the display tuners give.
 *
 * So the assertion each half needs is the same shape: a value the surface cannot
 * draw must be REFUSED BY NAME, and the values it can draw must reach the wire
 * unchanged. A test that only checked the accepted values would have passed on
 * both original defects.
 */

/** One entry's serialized node. An entry reads its value from its Infolist's record. */
function sizedEntryNode(mixed $entry, mixed $record): array
{
    return Infolist::make()->schema([$entry])->record($record)->toNode()['children'][0];
}

// --- Icons: v5's six-case IconSize, and nothing else ----------------------

it('accepts every one of v5\'s six icon sizes on both icon surfaces', function (string $size): void {
    expect(IconColumn::make('s')->size($size)->toArray()['size'])->toBe($size);
    expect(sizedEntryNode(IconEntry::make('s')->size($size), ['s' => true])['props']['size'])->toBe($size);
})->with(['xs', 'sm', 'md', 'lg', 'xl', '2xl']);

it('accepts the enum case as well as its string, on both icon surfaces', function (): void {
    expect(IconColumn::make('s')->size(IconSize::TwoExtraLarge)->toArray()['size'])->toBe('2xl');
    expect(sizedEntryNode(IconEntry::make('s')->size(IconSize::TwoExtraLarge), ['s' => true])['props']['size'])->toBe('2xl');
});

it('refuses an icon size outside the six, naming it and the six', function (string $size): void {
    // The assertion that would have caught the original. Before the typing,
    // every one of these was accepted, put on the wire, and drawn as `size-4`
    // along with every legal value, because the renderer read the prop nowhere.
    foreach ([IconColumn::make('s'), IconEntry::make('s')] as $surface) {
        expect(fn (): mixed => $surface->size($size))
            ->toThrow(InvalidArgumentException::class, $size);
    }
})->with(['3xl', 'large', 'base', '24px', '']);

it('lets an icon size be unset again', function (): void {
    expect(IconColumn::make('s')->size('lg')->size(null)->toArray())->not->toHaveKey('size');
});

// --- Images: v5's CSS length, and nothing else ----------------------------

it('normalises an integer image size to pixels on both image surfaces', function (): void {
    expect(ImageColumn::make('a')->size(24)->toArray()['size'])->toBe('24px');
    expect(sizedEntryNode(ImageEntry::make('a')->size(24), ['a' => '/x.png'])['props']['size'])->toBe('24px');
});

it('passes a CSS length through unchanged, in every unit it accepts', function (string $length): void {
    expect(ImageColumn::make('a')->size($length)->toArray()['size'])->toBe($length);
})->with(['24px', '2.5rem', '1em', '50%', '10vh', '10vw', '3ch']);

it('refuses an image size that is not a CSS length, naming it', function (string $size): void {
    // `sm`, `md` and `lg` are here deliberately: they are the three tokens that
    // USED to work, and refusing them by name is what makes the breaking change
    // loud instead of a silent repaint. The rest are what used to be accepted
    // and drawn as medium.
    foreach ([ImageColumn::make('a'), ImageEntry::make('a')] as $surface) {
        expect(fn (): mixed => $surface->size($size))
            ->toThrow(InvalidArgumentException::class, $size);
    }
})->with(['sm', 'md', 'lg', 'xs', '2xl', '24', 'auto', '24 px']);

it('lets an image size be unset again', function (): void {
    expect(ImageColumn::make('a')->size(24)->size(null)->toArray())->not->toHaveKey('size');
});

// --- The two vocabularies do not leak into each other ---------------------

it('keeps the icon and image size vocabularies apart', function (): void {
    // The positive control for both refusal sets above, and the structural
    // statement of the member: these are two DIFFERENT answers because v5 gives
    // two different answers, an enum for icons and a CSS length for images. A
    // single shared setter would pass every test above and still be wrong.
    expect(fn (): mixed => IconColumn::make('s')->size('24px'))->toThrow(InvalidArgumentException::class);
    expect(fn (): mixed => ImageColumn::make('a')->size('lg'))->toThrow(InvalidArgumentException::class);

    // And the concerns really are distinct, so the assertion above cannot be
    // passing because both surfaces happen to use one trait.
    expect(class_uses(IconColumn::class))->toHaveKey(HasIconDisplay::class);
    expect(class_uses(ImageColumn::class))->toHaveKey(HasImageDisplay::class);
});
