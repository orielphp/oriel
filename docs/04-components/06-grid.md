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

Column counts run from 1 to 12, spans from 1 to 12 or `full`, and only the six breakpoint keys above exist. Values outside this vocabulary throw at construction. The vocabulary is bounded on purpose: the renderer maps every value through a fixed table of Tailwind classes shipped with the package, and a class outside that table would not exist in the compiled stylesheet.

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md).

Related pages: [Section](02-section.md), [Fieldset](07-fieldset.md), [Stack](01-stack.md).
