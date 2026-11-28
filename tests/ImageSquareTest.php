<?php

declare(strict_types=1);

use Oriel\Oriel\Schema\Columns\ImageColumn;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\ImageEntry;

/*
 * v5's `square()` and the deprecated `height()` on ImageColumn (`tables/src/Columns/ImageColumn.php`
 * :80 and :102) and ImageEntry (`infolists/src/Components/ImageEntry.php` :84 and :116): a square
 * image takes its height as its width when no width is set, as a circular one does.
 */

it('sends square only when asked, beside the height it squares', function (): void {
    expect(ImageColumn::make('logo')->square()->imageHeight(60)->toArray())->toMatchArray(['square' => true, 'imageHeight' => '60px'])
        ->and(ImageColumn::make('logo')->toArray())->not->toHaveKey('square')
        ->and(ImageColumn::make('logo')->square(fn (): bool => false)->toArray())->not->toHaveKey('square')
        ->and(Infolist::make()->schema([ImageEntry::make('logo')->square()])->record(['logo' => '/x.png'])->toNode()['children'][0]['props'])->toMatchArray(['square' => true]);
});

it('takes v5\'s deprecated height() as imageHeight()', function (): void {
    expect(ImageColumn::make('logo')->height(40)->toArray())->toMatchArray(['imageHeight' => '40px'])
        ->and(Infolist::make()->schema([ImageEntry::make('logo')->height('3rem')])->record(['logo' => '/x.png'])->toNode()['children'][0]['props'])->toMatchArray(['imageHeight' => '3rem']);
});
