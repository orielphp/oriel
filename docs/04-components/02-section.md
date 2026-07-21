# Section

A section groups related content inside a bordered surface, with an optional heading and description. It is the container you reach for to give a region of the page its own visual identity, and it supersedes the earlier card component.

```php
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

Section::make('Billing')
    ->schema([
        Text::make('Your next invoice is due on the 1st.'),
    ])
```

## Adding a heading and a description

Pass the heading to `make()`, or set it later with `heading()`. `description()` adds a supporting line under the heading.

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Rate limiting')
    ->description('Prevent abuse by limiting the number of requests per period')
    ->schema([
        // ...
    ])
```

When you omit the heading and description, the section renders as a plain bordered surface around its content.

## Laying content out in columns

`columns()` arranges the section's children in a responsive grid, exactly as it does on a [Grid](06-grid.md). An integer applies from the `lg` breakpoint upward with a single column below, and a breakpoint array gives you per breakpoint control.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;

Section::make('Profile')
    ->columns(2)
    ->schema([
        TextInput::make('first_name')->label('First name'),
        TextInput::make('last_name')->label('Last name'),
    ])
```

## Making a section collapsible

`collapsible()` lets the reader fold the section's content behind its header, and `collapsed()` starts it folded (a collapsed section is collapsible by definition, so you do not need both). The open or closed state lives in the browser only; it resets on the next visit.

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Advanced settings')
    ->collapsible()
    ->schema([
        // ...
    ])
```

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Danger zone')
    ->collapsed()
    ->schema([
        // ...
    ])
```

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md) and [ADR-0004 Container layout defaults](../adr/0004-container-layout-defaults.md).

Related pages: [Grid](06-grid.md), [Fieldset](07-fieldset.md), [Stack](01-stack.md), [Rendering schemas](../03-rendering-schemas.md).
