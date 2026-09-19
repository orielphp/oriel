# Text

Text renders a run of inline text. It is the leaf you reach for whenever you need a sentence, a label, or a caption inside a larger layout.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('We will only use this to reply.')
```

The first argument to `make()` is the content. You can also set it explicitly with `content()`.

## Setting the content

`content()` sets the text to display. It is equivalent to passing the text to `make()`.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make()
    ->content('Last updated just now')
```

## Coloring the text

`color()` tints the text with one of the shared Oriel palette names: `gray`, `danger`, `success`, `warning`, or `info`. When you omit it, or pass `primary`, the text keeps the color of its surroundings, so a label inside a colored badge stays readable.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('Payment overdue')
    ->color('danger')
```

Text colors map to foreground tokens rather than filled surfaces, so `gray` reads as muted text and `danger` as destructive colored text. The palette is defined in [Theming](../08-theming.md), where a host can override any color.

## Tuning the type

`weight()`, `size()` and `fontFamily()` set the type. `color()` takes a name from the shared colour vocabulary and maps to a semantic foreground; an unset colour is inherited, which is what lets a badge's label take the badge's own foreground with no plumbing.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('ORD-4821')
    ->weight('bold')
    ->size('lg')
    ->fontFamily('mono')
```

`icon()` puts a decorative glyph beside the words, `iconPosition()` chooses the side (`before` is the default) and `iconSize()` sizes it independently of the text. The icon carries no accessible name, because the words beside it already say what it means.

Filament's `Text` has no `iconColor()` and neither does this one; a text icon takes the text's colour.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('Overdue')
    ->color('danger')
    ->icon('triangle-alert')
    ->iconPosition('after')
```

`tooltip()` adds a real tooltip, focusable and wired to the text by `aria-describedby`, rather than a native `title` that the keyboard never reaches.

`copyable()` offers the text for copying and `copyMessage()` sets what the reader is told afterwards (and implies `copyable()`, since a message about a copy nobody can make is inert). A copyable text renders as a button so it can be reached and pressed by keyboard.

```php
use Oriel\Oriel\Schema\Components\Text;

Text::make('ORD-4821')
    ->fontFamily('mono')
    ->copyMessage('Reference copied')
```

## Badges are their own node here

Filament makes a badge a modifier on text, `Text::badge()`. Oriel makes it [its own node](05-badge.md) whose label is a child text node, so a badge with an icon is the composition rather than a second set of setters:

```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Text;

Badge::make()
    ->color('warning')
    ->schema([
        Text::make('Pending')->icon('circle-alert'),
    ])
```

Design rationale: [ADR-0008 Actions](../adr/0008-actions.md), where the shared color vocabulary was introduced, [ADR-0010 Theming and tokens](../adr/0010-theming.md), which added text color, and [ADR-0086 Container chrome](../adr/0086-the-container-chrome.md), which completed the type tuners.

Related pages: [Badge](05-badge.md), [Heading](03-heading.md), [Theming](../08-theming.md).
