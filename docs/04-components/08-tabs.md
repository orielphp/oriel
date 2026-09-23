# Tabs

Tabs split a long schema into panels the reader moves between, showing one at a time. Each tab holds its own child schema and its own column grid.

```php
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tabs::make('Account settings')
    ->tabs([
        Tab::make('Profile')
            ->schema([
                TextInput::make('name')->label('Name'),
            ]),
        Tab::make('Notifications')
            ->schema([
                TextInput::make('reply_to')->label('Reply-to address'),
            ]),
    ])
```

The string passed to `Tabs::make()` names the tab list for assistive technology. There is no visible label element, so give it something a screen reader user can act on ("Account settings", not "Tabs").

Only `Tab` components may appear in `tabs()`. Anything else throws at construction, because a non-tab child has no trigger to render and would silently disappear.

## Choosing the opening tab

`activeTab()` takes the position of the tab to open, counting from 1. The first tab opens when you do not set it.

```php
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tabs::make('Account settings')
    ->activeTab(2)
    ->tabs([
        Tab::make('Profile')->schema([]),
        Tab::make('Billing')->schema([]),
    ])
```

## Laying a tab out in columns

`columns()` works on a tab exactly as it does on a [Grid](06-grid.md) or a [Section](02-section.md), and any child can span, start, or reorder itself within it.

```php
use Oriel\Oriel\Schema\Components\Fields\Textarea;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tab::make('Profile')
    ->columns(2)
    ->schema([
        TextInput::make('first_name')->label('First name'),
        TextInput::make('last_name')->label('Last name'),
        Textarea::make('bio')->label('Bio')->columnSpanFull(),
    ])
```

## Icons and badges

`icon()` puts a registered icon beside the label and `iconPosition()` moves it to the other side. `badge()` adds a count or short status, with `badgeColor()` and `badgeIcon()` decorating it.

```php
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tab::make('Notifications')
    ->icon('circle-alert')
    ->badge(3)
    ->badgeColor('warning')
    ->schema([])
```

Icon names come from the renderer's registry. An unregistered name renders nothing and warns in development, so register the icons your application uses.

## Presentation

`contained(false)` drops the bordered surface the panels sit on. `vertical()` puts the tab list beside the panels instead of above them, which also switches the keyboard navigation to the up and down arrows. `scrollable(false)` lets an overflowing tab list wrap onto a second line instead of scrolling sideways. This is where Oriel diverges from Filament: v5's `scrollable(false)` measures each tab and collapses the ones that overflow into an ellipsis "more" dropdown, rather than wrapping. Both keep every tab reachable, and the scrolling default behaves identically in both; only the non-scrolling overflow treatment differs. A scrolling list carries no visible scrollbar, because the list is a single row of fixed height and a scrollbar would take half of it; it scrolls with the wheel, the trackpad, and the arrow keys, which move between tabs and bring each one into view.

```php
use Oriel\Oriel\Schema\Components\Tabs;

Tabs::make('Account settings')
    ->vertical()
    ->contained(false)
    ->tabs([])
```

## Keeping the active tab in the URL

Which tab you are looking at is navigational state, so it belongs in the URL rather than in a stored preference. `persistTabInQueryString()` writes the active tab to a query parameter, and a visit to that URL opens the same tab.

```php
use Oriel\Oriel\Schema\Components\Tabs;

Tabs::make('Account settings')
    ->persistTabInQueryString()
    ->tabs([])
```

The argument is the parameter name, defaulting to `tab`. Pass your own when a page carries more than one tabbed schema.

```php
use Oriel\Oriel\Schema\Components\Tabs;

Tabs::make('Account settings')
    ->persistTabInQueryString('settings')
    ->tabs([])
```

The value written is the tab's key, which is derived from a slug of its label. Set `key()` on a tab when you want a stable URL that survives a reword of the label.

```php
use Oriel\Oriel\Schema\Components\Tabs\Tab;

Tab::make('Danger zone')
    ->key('danger')
    ->schema([])
```

## Validation errors in a tab you cannot see

A form must never hide a validation failure. When a submit fails, the tabs component activates the first tab containing an error and marks every tab that contains one, so a second failure elsewhere is visible rather than waiting to surprise you. Read [Errors in hidden tabs](../05-forms/07-validation.md) for the full contract.

## Accessibility

The tab list carries the label you pass to `make()`. Arrow keys move between tabs and wrap around at the ends, Home and End jump to the first and last, and the focused tab activates as you go. The error marker is an icon plus text a screen reader announces, never colour alone.

## Deferring the loading of content

`deferLoading()` on a `Tab` withholds that tab's panel content until you select it. The tab itself, its label, its icon, and its badge, stays in the tab list and is clickable from the first response; if the fetch fails, leaving the tab and coming back to it tries again.

```php
use Oriel\Oriel\Schema\Components\Tabs;
use Oriel\Oriel\Schema\Components\Tabs\Tab;
use Oriel\Oriel\Schema\Components\Text;

Tabs::make('Report')
    ->tabs([
        Tab::make('Summary')->schema([Text::make('Eager')]),
        Tab::make('History')
            ->deferLoading()
            ->schema([Text::make('Expensive to compute')]),
    ])
```

A tab needs no explicit `key()` to defer, because its key is already derived from its label, the same slug [persisting the active tab in the URL](#keeping-the-active-tab-in-the-url) reads; set one yourself with `key()` if you plan to reword the label later. See [Deferring without a region](../21-deferred-regions.md#deferring-without-a-region) for the full mechanism, the refusals, and how a tab's deferral compares with a table's.

Design rationale: [ADR-0032 Layout completion](../adr/0032-layout-completion.md) and [ADR-0099 Deferring without a region](../adr/0099-deferring-without-a-region.md).

Related pages: [Flex](09-flex.md), [Grid](06-grid.md), [Section](02-section.md), [Validation](../05-forms/07-validation.md), [Deferred regions](../21-deferred-regions.md#deferring-without-a-region).
