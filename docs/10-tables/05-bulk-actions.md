# Bulk actions

A bulk action operates on the rows a reader selects. Add one and the table grows a selection checkbox column, a per page select all, and a toolbar that reveals the action once a selection exists. Firing it posts the selected row keys to your route, which does the work and redirects back.

## Adding a bulk action

`BulkAction::make()` mirrors an ordinary action: it carries a label, a color, an optional confirmation, and the same modal chrome. Its `action()` names the route the selected keys post to.

```php
use Oriel\Oriel\Schema\Components\BulkAction;

BulkAction::make('Deactivate selected')
    ->action(route('users.deactivate'))
    ->color('danger')
    ->requiresConfirmation()
    ->modalHeading('Deactivate selected users?')
    ->modalDescription('This will deactivate the :count selected users.')
    ->modalSubmitActionLabel('Deactivate')
    ->modalCancelActionLabel('Keep active')
```

The `:count` token in the confirmation copy is filled in on the client with the number of selected rows, so the reader confirms against the real count. A bulk action posts its keys in the request body, so it never navigates: calling `url()` on it, or leaving a `{key}` placeholder in its `action()`, throws as you build it, because neither has meaning for a set of rows.

## Registering toolbar actions

`toolbarActions()` places actions in the table's toolbar. It takes bulk actions, plain actions, and groups together, following Filament v5. A plain action is always visible, while a bulk action appears once a row is selected.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->columns([
        TextColumn::make('name')->label('Name')->sortable(),
        TextColumn::make('email')->label('Email'),
    ])
    ->toolbarActions([
        Action::make('New user')->action(route('users.store')),
        BulkAction::make('Deactivate selected')
            ->action(route('users.deactivate'))
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('Deactivate the :count selected users?'),
    ])
    ->records([
        ['name' => 'Ada Lovelace', 'email' => 'ada@example.com'],
    ])
```

The selection checkbox column appears automatically as soon as the toolbar carries a bulk action. You never add it yourself.

Bulk actions can also be gathered into a group. An `ActionGroup` of bulk actions collects behind the same "Bulk actions" menu, and a group nested one level inside it becomes a labelled section, the same section mapping that [grouped actions](../06-actions.md#grouping-items-into-a-section) use.

## Handling the submission

A bulk action posts to its route as an ordinary form submission carrying two fields: `records`, the array of selected row keys, and `mode`, which is always `explicit` in this release. Your route validates every key and never trusts the client: only keys travel, never row data, so each key is checked against a real, authorized record exactly as you would treat any request parameter.

```php
public function deactivate(Request $request)
{
    $validated = $request->validate([
        'records' => ['required', 'array', 'min:1'],
        'records.*' => ['string', 'exists:users,id'],
        'mode' => ['required', 'in:explicit'],
    ]);

    User::whereKey($validated['records'])->each->deactivate();

    Notification::make()
        ->title(count($validated['records']).' users deactivated')
        ->warning()
        ->send();

    return back();
}
```

The count you report comes from the validated keys, not from a number the client sent. A key the reader was never offered fails the `exists` rule and the action does nothing. Partial failure, where some keys are valid and others are not, is yours to decide: the framework transports the keys, and your route chooses how to report a mixed result.

## How the selection behaves

The header checkbox selects every row on the current page and shows an indeterminate state when only some are selected. The selection is a set of row keys, so it survives paging: a reader can select rows on one page, move to another, select more, and act on all of them at once. Changing the search term or a filter clears the selection, matching Filament, while sorting and paging leave it intact. After a bulk action completes the selection is kept, so a reader can run a second action on the same rows.

Selecting every matching record across all pages, beyond the ones loaded, is not in this release. It needs the server to resolve the selection against the filtered query, which a later record adds; the submission already carries the `mode` field so that arrives without a change to the request shape.

## Plain actions and the create modal

Because the toolbar takes plain actions too, a create form can live there. A plain action with an inline `->schema([...])` opens as a modal form, so a "New user" button in the toolbar completes the create, edit, and act loop without leaving the table. See [Modals and effects](../14-modals-and-effects.md) for the modal action mode.

Design rationale: [ADR-0019 Bulk actions](../adr/0019-bulk-actions.md), building on [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0012 Table interaction](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0018 Effects and modals](../adr/0018-effects-and-modals.md).

Related pages: [Row actions](04-row-actions.md), [Searching and filtering](03-searching-and-filtering.md), [Modals and effects](../14-modals-and-effects.md).
