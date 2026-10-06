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

## Disabling a section

`disabled()` takes a boolean or a closure and disables every field the section holds, at any depth, including the fields of a repeater inside it. Each field draws as disabled, and none of them is written: a value posted for one is dropped on every save path, as it is for a field that is disabled itself. A field's own `disabled(false)` does not lift the section's, as in Filament. The same method sits on Grid, Fieldset, Flex, Stack, Tabs' Tab, Wizard's Step, FusedGroup and Form.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;

Section::make('Billing')
    ->disabled(fn (string $operation): bool => $operation === 'edit')
    ->schema([
        TextInput::make('vat_number'),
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

## Remembering the collapsed state

`persistCollapsed()` remembers whether the reader left the section open or closed and restores it on their next visit. It implies `collapsible()`.

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Advanced settings')
    ->persistCollapsed()
    ->schema([
        // ...
    ])
```

The preference lives in the reader's browser, not on the server, so it is personal and never shared through a link. It is stored against the section's identity on that page, derived from the section's `key()` when you set one and from its heading otherwise. Set a key when the heading might be reworded and you want the preference to survive.

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Advanced settings')
    ->key('billing-advanced')
    ->persistCollapsed()
    ->schema([
        // ...
    ])
```

A section that is left in the state you declared stores nothing at all, so changing `collapsed()` later takes effect for readers who never touched it.

A collapsed section never hides a validation failure: if a submit fails on a field inside it, the section expands itself. See [Errors in hidden tabs](../05-forms/07-validation.md).

`persistCollapsed()` is a Section setting only. Repeater and Builder share `collapsible()` and `collapsed()` with Section, and Filament remembers each ITEM's collapsed state as well, but Oriel does not: remembering an item across visits needs a way to name that item that survives a page load, and a row that has never been saved has no such name. Their collapse is per-visit.

## Adding a footer and an aside

`footer()` puts components below the section's content, typically actions. `aside()` puts them beside it, stacking underneath on narrow screens. Both take an array of components, and both disappear entirely when empty.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

Section::make('API access')
    ->schema([
        TextInput::make('token_name')->label('Token name'),
    ])
    ->aside([
        Text::make('Tokens are shown once and cannot be recovered.'),
    ])
    ->footer([
        Action::make('Revoke all tokens')->action('/tokens/revoke')->color('danger'),
    ])
```

The section's own `columns()` grid governs the content region only, so an aside never competes with it for the same space.

Collapsing a section takes its footer away with its content, so a collapsed section is a header on its own, padded evenly. Anything a reader needs to see while the section is shut belongs in the description rather than the footer.

## Chrome: the icon, the surface and the header region

A section carries the same chrome every Oriel container does, and every one of these is presentation only: nothing here changes what the section contains or how its content behaves.

`icon()` puts a glyph at the start of the header, from the same curated icon names a table column uses. `iconColor()` colours it from the shared colour vocabulary, independently of anything else on the section, and `iconSize()` takes one of `sm`, `md`, `lg` or `xl` (`lg` is the default).

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Delivery')
    ->icon('info')
    ->iconColor('info')
    ->schema([
        // ...
    ])
```

The icon is decorative. A reader using a screen reader hears the heading, which is the section's name, and hears nothing at all for the icon, because it repeats what the heading already says. That also means an icon never changes the name of a collapsible section's trigger.

`compact()` tightens the padding, `secondary()` gives the section a muted fill instead of the ordinary one, and `divided()` rules a line between the section's children rather than spacing them apart.

```php
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

Section::make('Recent activity')
    ->compact()
    ->secondary()
    ->divided()
    ->schema([
        Text::make('Invoice paid'),
        Text::make('Plan changed'),
    ])
```

`contained(false)` removes the section's surface entirely, leaving the heading and content stacked on the page. Use it when the section is structuring content that already sits inside something bordered.

```php
use Oriel\Oriel\Schema\Components\Section;

Section::make('Delivery')
    ->contained(false)
    ->schema([
        // ...
    ])
```

`headerActions()` puts components at the end of the header row, beside the heading. `afterHeader()` is the same region under Filament's other name for it, so calling both means the last call wins.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Section;

Section::make('API access')
    ->headerActions([
        Action::make('Rotate')->action('/tokens/rotate'),
    ])
    ->schema([
        // ...
    ])
```

Filament's `footerActions()` and `footerActionsAlignment()` have no separate setters here, because `footer()` already covers them: an Oriel action is an ordinary component, so it drops straight into the footer, and alignment is a [Flex](09-flex.md) around it. Note the `grow(false)`: a flex item fills the free space by default, so without it a lone action stretches across the row and there is nothing left for `align()` to move it through.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Section;

Section::make('API access')
    ->footer([
        Flex::make([
            Action::make('Revoke all tokens')->action('/tokens/revoke')->color('danger')->grow(false),
        ])->align('end'),
    ])
    ->schema([
        // ...
    ])
```

## Deferring the loading of content

`deferLoading()` withholds a section's children until its placeholder scrolls into view, while the section paints itself immediately: its heading, description, header actions, footer, and aside all render on the first response, and only the schema inside is missing until the follow-up fills it. If the section is also `collapsible()`, that means expanded and scrolled into view; if the fetch fails, leaving and returning to the viewport tries again.

```php
use Oriel\Oriel\Schema\Components\Section;
use Oriel\Oriel\Schema\Components\Text;

Section::make('Activity')
    ->key('activity')
    ->deferLoading()
    ->schema([
        Text::make('The last thirty days of activity.'),
    ])
```

A deferred section needs a `key()`, because the renderer asks for a deferred node's content by that key. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the full mechanism, the refusals, and how it compares with deferring a table.

Design rationale: [ADR-0028 Layout](../adr/0028-layout-grid-section-fieldset.md), [ADR-0032 Layout completion](../adr/0032-layout-completion.md), [ADR-0086 Container chrome](../adr/0086-the-container-chrome.md), [ADR-0004 Container layout defaults](../adr/0004-container-layout-defaults.md), and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Callout](11-callout.md), [Grid](06-grid.md), [Fieldset](07-fieldset.md), [Tabs](08-tabs.md), [Flex](09-flex.md), [Stack](01-stack.md), [Rendering schemas](../03-rendering-schemas.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
