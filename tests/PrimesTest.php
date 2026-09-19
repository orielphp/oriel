<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Components\Icon;
use Oriel\Oriel\Schema\Components\Image;
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;
use Oriel\Oriel\Schema\Enums\FontFamily;
use Oriel\Oriel\Schema\Enums\IconPosition;
use Oriel\Oriel\Schema\Enums\TextSize;

it('refuses an image with no alt text, and takes an empty string as the decorative case', function () {
    expect(fn (): Image => Image::make('/logo.png'))
        ->toThrow(InvalidArgumentException::class, 'needs a url and alt text');

    // The control: an EXPLICIT empty alt is the author declaring decoration,
    // and it serializes rather than being treated as absent.
    expect(Image::make('/logo.png', '')->toNode()['props'])
        ->toBe(['url' => '/logo.png', 'alt' => '']);
});

it('takes an integer image dimension as pixels and a string as the length it is', function () {
    expect(Image::make('/logo.png', 'Logo')->imageSize(64)->toNode()['props'])
        ->toBe(['url' => '/logo.png', 'alt' => 'Logo', 'imageWidth' => '64px', 'imageHeight' => '64px'])
        ->and(Image::make('/logo.png', 'Logo')->imageWidth('12rem')->toNode()['props']['imageWidth'])
        ->toBe('12rem');
});

it('omits an images alignment at the start default', function () {
    expect(Image::make('/logo.png', 'Logo')->alignment('start')->toNode()['props'])
        ->toBe(['url' => '/logo.png', 'alt' => 'Logo'])
        ->and(Image::make('/logo.png', 'Logo')->alignment('center')->toNode()['props']['alignment'])
        ->toBe('center');
});

it('refuses an icon node with no icon', function () {
    expect(fn (): Icon => Icon::make())
        ->toThrow(InvalidArgumentException::class, 'needs an icon name');
});

it('carries an icon label only when the author gave one, because it decides the naming', function () {
    expect(Icon::make('info')->toNode()['props'])->toBe(['icon' => 'info'])
        ->and(Icon::make('info')->label('Information')->toNode()['props']['label'])->toBe('Information');
});

it('omits a list size at its medium default and rejects a size outside the vocabulary', function () {
    expect(UnorderedList::make([Text::make('One')])->size(TextSize::Medium)->toNode())
        ->not->toHaveKey('props')
        ->and(UnorderedList::make([Text::make('One')])->size('sm')->toNode()['props'])
        ->toBe(['size' => 'sm'])
        ->and(fn (): UnorderedList => UnorderedList::make()->size('enormous'))
        ->toThrow(InvalidArgumentException::class, 'The text size must be one of');
});

it('rejects a text tuner outside its vocabulary rather than passing it to the wire', function () {
    expect(fn (): Text => Text::make('Hi')->fontFamily('comic'))
        ->toThrow(InvalidArgumentException::class, 'The font family must be one of')
        ->and(fn (): Text => Text::make('Hi')->iconPosition('sideways'))
        ->toThrow(InvalidArgumentException::class, 'The icon position must be one of');

    // The control: the vocabulary's own members pass, by enum and by string.
    expect(Text::make('Hi')->fontFamily(FontFamily::Mono)->toNode()['props']['fontFamily'])->toBe('mono')
        ->and(Text::make('Hi')->iconPosition(IconPosition::After)->toNode()['props']['iconPosition'])->toBe('after');
});

it('implies copyable from copyMessage, because a message about an impossible copy is inert', function () {
    expect(Text::make('Hi')->copyMessage('Copied')->toNode()['props'])
        ->toBe(['content' => 'Hi', 'copyable' => true, 'copyMessage' => 'Copied']);
});
