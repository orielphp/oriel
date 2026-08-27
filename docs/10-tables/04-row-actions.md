# Row actions

A row action is a button at the end of every table row. You define the action once on the table, and the renderer draws it for each row, so a "View" or a "Deactivate" button sits beside each record. A row action is an ordinary [action](../06-actions.md), so it navigates to a url or posts to a route with the same confirmation and notification behaviour an action has anywhere else.

## Adding row actions

`recordActions()` takes the actions to show at the end of each row, following Filament's name. Each one is an `Action`, defined once for the whole table rather than once per row.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->recordActions([
        Action::make('View')->url('/users/{key}'),
    ])
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace'],
    ])
```

## Pointing an action at a row

Because one action definition serves every row, it names the row it acts on with the `{key}` placeholder. The renderer replaces `{key}` with that row's key, URL encoded, so `/users/{key}` becomes `/users/1` for the first row and a key with reserved characters stays a single path segment. The placeholder works in both `url()` and `action()`.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Deactivate')
    ->action('/users/{key}/deactivate')
    ->color('danger')
    ->requiresConfirmation()
```

`{key}` is the only placeholder a row action may use. A url or action carrying any other placeholder is rejected as you build the table, rather than producing a broken link at render, so a typo is caught early.

A record action's [form modal](../06-actions.md#collecting-input-in-a-modal) `prefill()` url may carry `{key}` too, substituted per row exactly like `url()` and `action()`.

## Navigating and acting

A row action reuses the [action](../06-actions.md) vocabulary unchanged. `url()` navigates to the row's page, and `action()` posts to a route, which pairs naturally with `requiresConfirmation()` for a destructive action and raises its result through the notification channel a host toaster shows. The confirmation modal and its wording are the same ones an action uses anywhere else.

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Deactivate')
    ->action('/users/{key}/deactivate')
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Deactivate this user?')
    ->modalSubmitActionLabel('Yes, deactivate')
```

## Preserving table state

A row action fires from a table that may be searched, filtered, sorted, and paginated, and all of that state lives in the page URL query string. Point `action()` at a route that redirects with `back()` rather than `to_route()`, so the redirect keeps the query string and the user stays on the same filtered page instead of landing on an unfiltered first one. `back()` reads the request `Referer`, which the table sends with every action, so it preserves the state even though Laravel leaves the session previous URL untouched for a table's ajax navigations. The [Preserving table state](../06-actions.md#preserving-table-state) note on the actions page shows the handler shape.

## Giving every row action the same treatment

`modifyUngroupedRecordActionsUsing()` runs a closure over each row action as it is declared, so a house style lands in one place rather than on every action.

```php
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

Table::make('labels')
    ->modifyUngroupedRecordActionsUsing(fn (Action $action) => $action->link())
    ->recordActions([
        Action::make('Edit')->url('/labels/{key}/edit'),
        Action::make('Archive')->action('/labels/{key}/archive'),
    ])
```

The closure receives the action and configures it through the same setters you would have called by hand, so anything an action can be given, this can give it. A setter the action itself carries wins, because the author writes it after.

Only ungrouped actions are reached, which is what the name says. An [action group](#grouping-row-actions) is skipped, and so are the actions inside it: a grouped action is configured where it is declared. That is Filament's own scope for this method.

It composes with `Table::configureUsing()`, which is where it earns its keep: one registration in a service provider gives every table in the application the same row-action treatment, and a single table can still override it.

`pushRecordActions()` is the appending form of `recordActions()`, matching `pushColumns()`, and is the call the modifier runs inside.

## Grouping row actions

When a row carries more than a couple of actions, `recordActions()` accepts an [action group](../06-actions.md#grouping-actions) alongside plain actions, so you can keep the primary action in the open and collect the rest behind a kebab menu at the end of the row. The `{key}` placeholder works the same inside a group: the renderer substitutes each row's key through the grouped and sectioned actions, so a grouped action points at its row exactly as an inline one does.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->columns([
        TextColumn::make('name')->label('Name'),
    ])
    ->recordActions([
        Action::make('View')->url('/users/{key}'),
        ActionGroup::make([
            Action::make('Send reminder')->action('/users/{key}/remind'),
            ActionGroup::make([
                Action::make('Deactivate')
                    ->action('/users/{key}/deactivate')
                    ->color('danger')
                    ->requiresConfirmation(),
            ])
                ->label('Danger zone'),
        ]),
    ])
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace'],
    ])
```

The same placeholder rule applies through the group: a grouped url or action carrying any placeholder other than `{key}` is rejected as you build the table, so a typo inside a menu is caught as early as one on an inline action.

## Making the whole row navigate

`recordUrl()` makes an entire row navigable to its own detail page, rather than only a dedicated row action. Pass a closure that receives the row's `record` and returns the url; it runs once per row, so it can vary the destination however the record demands. Clicking anywhere in the row navigates, and the row's first visible text column renders as a real link, so the destination is reachable by keyboard and announced by assistive technology exactly as any other link on the page. A pinned image column such as an avatar is skipped, since a text link is announced far more usefully than an image one. `openRecordUrlInNewTab()` opens that link in a new tab instead, evaluated once for the whole table since it is not something a single row varies.

<!-- oriel:parity nodes/table-record-url.json -->
```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->columns([
        TextColumn::make('name')->label('Name'),
        TextColumn::make('role')->label('Role')
            ->formatStateUsing(fn (string $state): string => strtoupper($state)),
    ])
    ->recordUrl(fn (array $record): string => '/members/'.$record['_key'])
    ->openRecordUrlInNewTab(fn (): bool => true)
    ->emptyStateHeading('No members yet')
    ->records([
        ['_key' => '1', 'name' => 'Ada Lovelace', 'role' => 'owner'],
        ['_key' => '2', 'name' => 'Grace Hopper', 'role' => 'admin'],
    ])
```

A row's own `recordUrl()` and its row actions coexist: clicking a row action button, including opening the kebab menu, fires that action rather than navigating the row, so the two never conflict. The same guard covers an [editable cell](02-columns.md#editable-columns): clicking a switch, a select, or an input never navigates the row. A row this is set on gains a reserved `_url` key alongside its `_key` on the wire; a row it resolved to nothing for carries neither more nor less than it always did.

Which cell carries the row's actual link is decided by [anchor precedence](02-columns.md#anchor-precedence). A column with its own `url()` or `action()`, and any editable column, is skipped, because a link or a control nested inside the row's own link is invalid markup.

Design rationale: [ADR-0012 Table interaction v2](../adr/0012-tables-search-filters-row-actions.md), [ADR-0008 Actions](../adr/0008-actions.md), [ADR-0015 Action groups](../adr/0015-action-groups.md), [ADR-0017 Serialization-time closures](../adr/0017-serialization-time-closures.md), and [ADR-0033 Editable columns and cell links](../adr/0033-editable-columns-and-cell-links.md).

Related pages: [Actions](../06-actions.md), [Columns](02-columns.md), [Searching and filtering](03-searching-and-filtering.md), [Tables getting started](01-getting-started.md), [Closures](../13-closures.md).
