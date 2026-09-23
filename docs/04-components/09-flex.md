# Flex

A flex row lays its children out side by side, sharing the available width between them. Reach for it when you want a row of panels of unequal width, which is the case a [Grid](06-grid.md)'s equal columns handle awkwardly.

```php
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Section::make('Details')
        ->schema([
            Text::make('The main panel.'),
        ]),
    Section::make('Summary')
        ->schema([
            Text::make('The narrower panel beside it.'),
        ]),
])
```

## Stacking on narrow screens

By default the row stays horizontal at every width. `from()` names the breakpoint at which it becomes horizontal, stacking below that.

```php
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Text::make('Left'),
    Text::make('Right'),
])->from('md')
```

The breakpoints are `default`, `sm`, `md`, `lg`, `xl`, and `2xl`, the same set every other layout component uses. `from('default')` means horizontal everywhere, which is what leaving it unset already does.

## Controlling which child takes the slack

Every child grows to fill the free space. `grow(false)` opts one out, so it takes only the width its content needs and the others absorb the rest.

```php
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Flex;

Flex::make([
    TextInput::make('street')->label('Street'),
    Select::make('country')
        ->label('Country')
        ->options(['us' => 'United States', 'gb' => 'United Kingdom'])
        ->grow(false),
])->from('md')
```

## Aligning the row

`align()` distributes the children along the row and takes `start`, `center`, `end`, or `between`. `verticalAlignment()` aligns them across it and takes `start`, `center`, or `end`. Both default to `start`.

```php
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Text::make('Left'),
    Text::make('Right'),
])
    ->from('md')
    ->align('between')
    ->verticalAlignment('center')
```

## Keeping a row in view

`sticky()` keeps the row at the bottom of the screen while the page scrolls past it, and settles it back into place once its real position is in view. It is worth having on a row of actions beneath a long form, where the reader would otherwise scroll to the end to find the button.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;

Flex::make([
    Action::make('Save')->action('/projects/1'),
])
    ->align('end')
    ->sticky()
```

The row keeps its own background while it is pinned, so the content it is holding still does not read through it.

## What does not apply inside a flex row

A flex child is not a grid item, so `columnSpan()` and `columnStart()` have no meaning inside a flex row and are ignored. `columnOrder()` does work, because ordering applies to flex children as much as to grid ones.

```php
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Text::make('Declared first, shown second')->columnOrder(2),
    Text::make('Declared second, shown first')->columnOrder(1),
])
```

## Deferring the loading of content

`deferLoading()` withholds a flex row's children until its placeholder scrolls into view; the row renders immediately, and only its schema is missing until the follow-up fills it. If the fetch fails, leaving and returning to the viewport tries again.

```php
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Text;

Flex::make([
    Text::make('Left'),
    Text::make('Right'),
])
    ->key('row')
    ->deferLoading()
```

A deferred flex row needs a `key()`, because the renderer asks for a deferred node's content by that key. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the full mechanism, the refusals, and how it compares with deferring a table.

Design rationale: [ADR-0032 Layout completion](../adr/0032-layout-completion.md) and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Grid](06-grid.md), [Tabs](08-tabs.md), [Section](02-section.md), [Stack](01-stack.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
