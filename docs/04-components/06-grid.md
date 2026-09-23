# Grid

A grid arranges its children in responsive columns. It is the explicit horizontal layout container: children flow into the columns you declare, and any child can span more than one of them.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;

Grid::make()
    ->schema([
        TextInput::make('first_name')->label('First name'),
        TextInput::make('last_name')->label('Last name'),
    ])
```

## Setting the column count

`Grid::make()` defaults to two columns. Pass an integer for a fixed count, which applies from the `lg` breakpoint upward with a single column below it, so narrow screens stack automatically.

```php
use Oriel\Oriel\Schema\Components\Grid;

Grid::make(3)
    ->schema([
        // ...
    ])
```

## Responding to breakpoints

Pass a breakpoint array to control the count per screen size. The keys are `default`, `sm`, `md`, `lg`, `xl`, and `2xl`, applied mobile first, and `columns()` accepts the same shapes after construction.

```php
use Oriel\Oriel\Schema\Components\Grid;

Grid::make(['md' => 2, 'xl' => 4])
    ->schema([
        // ...
    ])
```

## Spanning columns

Any component inside a grid can take `columnSpan()`. An integer spans that many columns from the `lg` breakpoint upward, a breakpoint array gives per breakpoint spans, and the string `full` spans every column. `columnSpanFull()` spans every column at every breakpoint. Outside a grid, a span has no effect.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;

Grid::make()
    ->schema([
        TextInput::make('first_name')->label('First name'),
        TextInput::make('last_name')->label('Last name'),
        Textarea::make('bio')->label('Bio')->columnSpanFull(),
    ])
```

## Reordering children

`columnOrder()` changes where a child appears without moving it in your code, which is how you keep a sensible reading order for a screen reader while presenting the fields in a different visual order. It takes the same shapes as `columnSpan()`.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;

Grid::make()
    ->schema([
        TextInput::make('nickname')->label('Nickname')->columnOrder(['default' => 2]),
        TextInput::make('name')->label('Name')->required()->columnOrder(['default' => 1]),
    ])
```

Alongside the numbers 1 to 12 and their negatives, `columnOrder()` accepts `first` and `last`, which push a child to either end whatever the others declare.

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Text;

Grid::make()
    ->schema([
        Text::make('Always last')->columnOrder('last'),
    ])
```

Unlike a span, an order has no implicit base. A bare `columnOrder(3)` applies from the `lg` breakpoint upward and leaves everything below it alone, because an unset order is already the natural declaration order.

## Starting on a specific column

`columnStart()` places a child on a particular grid line, which is how you leave a deliberate gap or push a narrow field to the right edge.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Grid;

Grid::make(['md' => 12])
    ->schema([
        TextInput::make('postcode')
            ->label('Postcode')
            ->columnSpan(['md' => 4])
            ->columnStart(['md' => 9]),
    ])
```

It accepts the numbers 1 to 12, their negatives (counting from the end), and `auto`. Like `columnOrder()`, it has no implicit base.

`columnOrder()` also works inside a [Flex](09-flex.md) row, because ordering applies to flex children too. `columnSpan()` and `columnStart()` do not: they describe grid lines, so outside a grid they are ignored.

## The bounded vocabulary

Column counts run from 1 to 12, spans from 1 to 12 or `full`, orders and starts from 1 to 12 or -1 to -12 plus their keywords, and only the six breakpoint keys above exist. Values outside this vocabulary throw at construction. The vocabulary is bounded on purpose: the renderer maps every value through a fixed table of Tailwind classes shipped with the package, and a class outside that table would not exist in the compiled stylesheet.

## Deferring the loading of content

`deferLoading()` withholds a grid's children until its placeholder scrolls into view; the grid renders immediately, and only its schema is missing until the follow-up fills it. If the fetch fails, leaving and returning to the viewport tries again.

```php
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Text;

Grid::make(2)
    ->key('cards')
    ->deferLoading()
    ->schema([
        Text::make('First card'),
        Text::make('Second card'),
    ])
```

A deferred grid needs a `key()`, because the renderer asks for a deferred node's content by that key. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the full mechanism, the refusals, and how it compares with deferring a table.

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md), [ADR-0032 Layout completion](../adr/0032-layout-completion.md), and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Section](02-section.md), [Fieldset](07-fieldset.md), [Flex](09-flex.md), [Tabs](08-tabs.md), [Stack](01-stack.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
