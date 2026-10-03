# Soft deletes

A soft-deleted record is still in the table, just hidden. Oriel gives you the three things that turn Laravel's `SoftDeletes` trait into a feature a reader can use: a filter that switches between live, deleted and all records, row actions that restore or permanently remove one record, and their selection twins.

Everything here assumes the model already uses `Illuminate\Database\Eloquent\SoftDeletes`. Oriel adds no column and no table of its own.

## The trashed filter

`TrashedFilter::make()` returns a configured ternary filter, so it drops into `filters()` beside any other:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

Table::make('projects')
    ->columns([TextColumn::make('name')])
    ->filters([
        TrashedFilter::make(),
    ]);
```

Three states, matching Filament: **Without deleted records** is the default, **With deleted records** shows everything, and **Only deleted records** shows the trash.

The default matters more than it looks. The blank state is a real query rather than an absent filter, so simply declaring the filter scopes the list to live records. Adding it to an existing table does not start leaking deleted rows until a reader chooses to see them.

Because it returns a `TernaryFilter`, every setter on one is still available:

```php
use Oriel\Oriel\Schema\Filters\TrashedFilter;

TrashedFilter::make()->label('Archive state');
```

It refuses loudly if the model does not soft-delete, naming the model and the trait, rather than failing deep inside the query pipeline.

## Row actions

Three presets, and exactly one of them appears on any given row:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([TextColumn::make('name')])
    ->recordActions([
        RestoreAction::make()->action('/projects/{key}/restore'),
        ForceDeleteAction::make()->action('/projects/{key}/force'),
        DeleteAction::make()->action('/projects/{key}'),
    ]);
```

Each preset carries its own label, colour, HTTP verb and confirmation, so what you write is the endpoint. `RestoreAction` and `ForceDeleteAction` appear only on a deleted record; `DeleteAction` takes itself away once the record is already deleted, since deleting it again would do nothing.

That last part is the interesting bit, because a row action is serialized **once** for the whole table. The visibility that varies by record cannot live on the action, so the server resolves it per row and each row carries the keys of the actions it hides. You never see this unless you read the wire, and the renderer needs no configuration for it.

### Your own per-record action

The same mechanism is available to any action, not just these three:

```php
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Components\Action;

Action::make('Publish')
    ->key('publish')
    ->action('/projects/{key}/publish')
    ->visibleForRecord(fn (Model $record): bool => $record->status === 'draft');
```

`visibleForRecord()` and `hiddenForRecord()` take a closure receiving the record, evaluated once per row. They are separate from `visible()` and `hidden()`, which decide whether a component is serialized at all, once, for every row alike. Only a table asks them, of the row actions it draws, so an action drawn inside a modal, in a page header or body, in a table's own header or toolbar actions, as a repeater or builder item action, or as a wizard's next or previous control refuses them when it is built (a page opener whose modal draws a table keeps them, since a round trip from that table names the outer row); there, `visible()` and `hidden()` with a closure reading `$record` are asked with the row the modal lends.

An action that hides itself per row this way also refuses a mount request for a row that hides it, at the top level, as a group member and as the only member of a group. Like any action that asks about its row, it draws its modal after a round trip that names the row, and it needs a `key()`. A relation manager table drawn outside a Page keeps refusing a modal that reads the record, with the message that names the fix.

Two rules the builder enforces as you write it, both because a row names what it hides:

- An action that varies by record must carry `key()`. Without one, a row has no way to name it.
- Two row actions cannot share a key within one table, or a row could not say which of them it meant. The rule reaches through groups: an action inside a group counts beside the ones outside, so the same preset cannot appear both inline and in a menu.

A key stays optional on every action that asks no per-record question. The builder checks both rules again when the table is serialized, so a condition or a key chained on an action after `recordActions()` is caught then.

Groups work too, at any depth. An action inside an `ActionGroup` that varies by record is dropped from the menu of the rows that hide it, and the rest of the menu stays. If every action inside a group is hidden for a row, or the group's own condition hides it, the group hides itself on that row rather than drawing a trigger that opens onto an empty menu. A group that hides is named alone in the row, and a group that stays names only the members it loses. A group that has any per-record member or condition needs a `key()` of its own, as a lone action does.

```php
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;

ActionGroup::make([
    Action::make('Publish')
        ->key('publish')
        ->action('/projects/{key}/publish')
        ->visibleForRecord(fn (Model $record): bool => $record->status === 'draft'),
    Action::make('Archive')->action('/projects/{key}/archive'),
])->key('more');
```

A request that tries to open a member the row hides is refused by the server, the same as one for an action hidden on its own.

## Opening a deleted record

By default a deleted record 404s on view, edit, restore and force delete alike, because Laravel's global scope is on the query that resolves the `{record}` route parameter. One override turns the family on:

```php
use Illuminate\Database\Eloquent\SoftDeletingScope;

protected static function recordRouteBindingWithoutScopes(): array
{
    return [SoftDeletingScope::class];
}
```

This is opt-in rather than automatic, matching Filament, which generates the same override for `make:resource --soft-deletes` and leaves it off otherwise. Making it automatic would widen what every resource exposes by URL the day its model gained the trait.

It changes only record resolution, never the table's query. Record resolution starts from that query, so a scope the table declares also holds for the record routes. The trashed filter scopes that, and its default keeps the list live-only.

A relation manager has the same seam, `recordRouteBindingWithoutScopes()`, and it covers both of that class's resolution paths at once. It also has the four endpoints and the four actions: see [restoring and force deleting](../18-relation-managers.md#restoring-and-force-deleting).

### The endpoints

Registering a resource's routes gives you two more beside the existing `destroy`:

| Method | Path | Route name |
| --- | --- | --- |
| PUT | `{slug}/{record}/restore` | `{slug}.restore` |
| DELETE | `{slug}/{record}/force` | `{slug}.forceDelete` |

Both refuse loudly on a model that does not soft-delete.

## Bulk twins

`RestoreBulkAction`, `ForceDeleteBulkAction` and `DeleteBulkAction` are the selection versions, and they go in `toolbarActions()`:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([TextColumn::make('name')])
    ->toolbarActions([
        RestoreBulkAction::make()->action('/projects/bulk-restore'),
    ]);
```

They carry no per-record predicate, and none is possible: a toolbar action is drawn once for the whole table, so there is no row for one to vary against. Filament gates them on the trashed filter's state instead, which you write here as an ordinary `visible()` reading the request, since your schema is built per request.

**The table's state rides the endpoint for you, and you must not add it yourself.** A selection is re-resolved on the server against the table's own query, filters included, so a reader who selected deleted records while viewing the trash needs that filter state to reach the route. The client carries it: every bulk fire merges the table page's query string onto the action url before posting, so a bare `->action('/projects/bulk-restore')` arrives with the trashed filter already on it.

This page used to tell you to append the query string to the endpoint yourself. **Do not.** Corrected 2026-09-16: the two appends stacked and wrote a second `?` into the middle of a parameter, so `filter[trashed][value]=only` reached the route as the string `only?filter[trashed][value]=only`, failed the filter dialect's whitelist, fell back to the default live-only reading, and the operation reported success having restored nothing — the very outcome the advice was written to prevent. With two or more state parameters the damage was hidden, because the later pair overwrote the corrupted one; with one it was not.

If your route genuinely needs a parameter of its own, put it on the endpoint and it wins over an inherited one of the same name:

```php
use Oriel\Oriel\Schema\Components\RestoreBulkAction;

RestoreBulkAction::make()->action('/projects/bulk-restore?reason=audit');
```

## Reporting what a bulk operation actually did

Oriel does not send a bulk action's notification, because the outcome is decided inside the route you own. What it does give you is the arithmetic, which is the part that is easy to get wrong:

```php
use Oriel\Oriel\Actions\BulkProcessingReport;

$keys = ProjectResource::getTable()->selectedKeys($request);

$report = BulkProcessingReport::for(count($keys));

foreach ($projects as $project) {
    if (! $project->trashed() || ! $project->restore()) {
        $report->reportFailure();
    }
}

$report->notify();
```

`notify()` sends success, a warning naming both counts, or a failure, according to how much of the selection was processed. A run that skipped half its records says so instead of flashing a bare success, which is what Filament's own count exists to prevent.

If you want your own words, read `status()` (a `BulkProcessingStatus` of `Success`, `Partial` or `Failure`) and build the notification yourself, or pass overriding titles to `notify()`.

Two things worth knowing about the count. A key with no row behind it never reaches your handler at all, because existence is one of the gates `selectedKeys()` applies, so the report describes the selection that survived rather than the one that was claimed. And a per-record failure has to be one your operation refuses: `restore()` on a record that was never deleted saves happily and returns true, so the guard is yours to write.

Design rationale: [ADR-0080 The soft-delete cluster](../adr/0080-the-soft-delete-cluster.md).
