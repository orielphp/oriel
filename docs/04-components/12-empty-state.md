# Empty state

An empty state says "there is nothing here yet" and, usually, offers the thing that would fill it. It is an ordinary schema node, so it goes wherever you need one.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\EmptyState;

EmptyState::make('No invoices yet')
    ->description('Invoices appear here once an order ships.')
    ->icon('inbox')
    ->footer([
        Action::make('Create an invoice')->url('/invoices/create'),
    ])
```

The heading is required. It is the only thing a screen reader has to go on, because the icon beside it is decorative, so an empty state without one would announce nothing at all.

## Chrome

`icon()`, `iconColor()`, `iconSize()`, `compact()` and `contained()` are the same setters a [Section](../schemas/section.mdx) carries, and they mean the same things. One difference is worth knowing: `compact()` turns an empty state on its side rather than tightening it. The icon moves beside the text instead of above it and everything aligns to the start, which is what you want for an empty state inside a panel rather than filling a page.

```php
use Oriel\Oriel\Schema\Components\EmptyState;

EmptyState::make('No invoices yet')
    ->icon('inbox')
    ->compact()
    ->contained(false)
```

## This is not the table's empty state

A table has its own, reached through `emptyStateHeading()` and its siblings, and the two stay separate on purpose. A table's empty state knows whether the table is filtered and can offer to reset the filters; this one is a node you place, and knows nothing about its surroundings.

Design rationale: [ADR-0086 Container chrome](../adr/0086-the-container-chrome.md).

Related pages: [Section](../schemas/section.mdx), [Callout](11-callout.md), [Tables](../10-tables/01-overview.md).
