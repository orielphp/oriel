# Stack

A stack lays its children out vertically, one per row, with a consistent gap between them. It is the default way to compose a page: most Oriel trees begin with a stack at the root.

```php
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

Stack::make()
    ->schema([
        Heading::make('Your account')->level(1),
        Text::make('Manage your profile and preferences.'),
    ])
```

## Adding children

Pass the child components to `schema()`. They render in the order you list them, each on its own row.

```php
use Oriel\Oriel\Schema\Components\Badge;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

Stack::make()
    ->schema([
        Text::make('Subscription'),
        Badge::make('Active')->color('success'),
    ])
```

## Setting the gap

`gap()` sets the vertical spacing between children, in Tailwind spacing units (a `gap` of `6` is `1.5rem`). When you omit it, the stack uses its default spacing.

```php
use Oriel\Oriel\Schema\Components\Stack;

Stack::make()
    ->gap(6)
    ->schema([
        // ...
    ])
```

Stacking is a property of the container, not of its children, so a stacked item stays unaware that it is inside a stack. For horizontal composition, place children in a [Grid](06-grid.md) instead.

Design rationale: [ADR-0004 Container layout defaults](../adr/0004-container-layout-defaults.md).

Related pages: [Section](02-section.md), [Grid](06-grid.md), [Rendering schemas](../03-rendering-schemas.md).
