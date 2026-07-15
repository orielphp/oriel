# Badge

A badge is a small colored pill that labels a status or a category, such as "Active" or "Overdue". It draws the eye without taking up much room.

```php
use Oriel\Oriel\Schema\Components\Badge;

Badge::make('Active')
```

The text you pass to `make()` becomes the badge's label.

## Coloring the badge

`color()` sets the badge's surface color from the shared Oriel palette: `primary`, `gray`, `danger`, `success`, `warning`, or `info`. When you omit it, the badge uses the `primary` color.

```php
use Oriel\Oriel\Schema\Components\Badge;

Badge::make('Overdue')
    ->color('danger')
```

Unlike text, a badge paints a filled surface with a matching foreground, so `success` renders as a green pill and `danger` as a red one. The palette, including how a host overrides it, is covered in [Theming](../08-theming.md).

Design rationale: [ADR-0008 Actions](../adr/0008-actions.md) and [ADR-0010 Theming and tokens](../adr/0010-theming.md).

Related pages: [Text](04-text.md), [Theming](../08-theming.md).
