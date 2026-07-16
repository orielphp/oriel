# Row actions

A row action is a button at the end of every table row. You define the action once on the table, and the renderer draws it for each row, so a "View" or a "Deactivate" button sits beside each record. A row action is an ordinary [action](../06-actions.md), so it navigates to a url or posts to a route with the same confirmation and notification behaviour an action has anywhere else.

## Adding row actions

`recordActions()` takes the actions to show at the end of each row, following Filament's v4 name. Each one is an `Action`, defined once for the whole table rather than once per row.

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

Design rationale: [ADR-0012 Table interaction v2](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0008 Actions](../adr/0008-actions.md).

Related pages: [Actions](../06-actions.md), [Searching and filtering](03-searching-and-filtering.md), [Tables getting started](01-getting-started.md).
