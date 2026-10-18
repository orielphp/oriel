# Icon, Image and unordered list

Three small nodes for the things a schema needs that are not text: a glyph, a picture, and a list.

## Icon

```php
use Oriel\Oriel\Schema\Components\Icon;

Icon::make('circle-check')
    ->color('success')
    ->size('lg')
    ->label('Paid')
```

Icon names come from the same curated registry a table column uses, and an unknown one renders nothing.

`label()` is how a screen reader hears the icon, and it changes what the icon IS. With a label the icon is content and is announced; without one it is decorative and is hidden. That is the opposite of an icon beside a heading or a value, which is always hidden because the words next to it already say what it means. Here there are no words, so an unlabelled icon would be invisible to a reader who cannot see it.

## Image

```php
use Oriel\Oriel\Schema\Components\Image;

Image::make('/img/receipt.png', 'A scanned receipt')
    ->imageSize(64)
    ->alignment('center')
```

Both the URL and the alt text are required. Pass `alt: ''` to declare an image decorative, which is a statement you make rather than a default you fall into.

`imageWidth()`, `imageHeight()` and `imageSize()` take a number of pixels or any CSS length, so `imageWidth('12rem')` works as well as `imageWidth(192)`.

This is not an [image entry](../17-infolists.md), which reads a record's field and can stack avatars or round a thumbnail. This one is a picture you place.

## Unordered list

```php
use Oriel\Oriel\Schema\Components\Text;
use Oriel\Oriel\Schema\Components\UnorderedList;

UnorderedList::make([
    Text::make('Ships on Tuesday'),
    Text::make('Arrives on Thursday'),
])->size('sm')
```

The list holds components rather than strings, so anything can go in an item. It renders a real `<ul>`, which is the point: a screen reader announces how many items there are and which one it is on, and a stack of text nodes conveys none of that.

Items flow into two columns from the small breakpoint up, matching Filament. `columns()` overrides that as it does on a [Grid](../schemas/grid.mdx).

Design rationale: [ADR-0086 Container chrome](../adr/0086-the-container-chrome.md).

Related pages: [Text](../schemas/text-heading-badge.mdx), [Badge](../schemas/text-heading-badge.mdx), [Stack](../schemas/stack.mdx), [Infolists](../17-infolists.md).
