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

Bulk actions can also be gathered into a group. An `ActionGroup` of bulk actions collects behind the same "Bulk actions" menu, and a group nested one level inside it becomes a labelled section, the same section mapping that [grouped actions](../06-actions.md#grouping-items-into-a-section) use. The ADR-0015 depth cap applies here unchanged: a bulk-action group allows one level of nested section and no deeper, so a group inside a section throws at construction just as it does for row and toolbar action groups.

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

## Selecting all matching records

Selecting the current page has a companion for the whole result set. Once a selection exists and more records match than are selected, the banner offers "Select all N", where N is every record matching the active search and filters across every page. Taking it switches the selection to all mode, where the banner reads "All N selected" and a "Deselect all" control replaces the clear. In all mode every row reads selected, and unticking one keeps all mode while excluding just that row, so acting on all but a handful is a click each rather than ticking thousands by hand. This mirrors Filament's tracking selection.

The count in the banner and the confirmation is the client's effective count, the matching total minus the excluded rows, shown without a round trip. The server never trusts it. At submit time the route re-resolves the matching set and reports its own count, so the number that reaches your notification is the server's, not the client's, and a divergence caused by data changing between the render and the submit resolves in the server's favor.

### The submission contract

The body is mode discriminated. Explicit mode is unchanged, `{ records: [keys], mode: 'explicit' }`. All mode carries the exclude list instead of the keys, `{ mode: 'all', deselected: [keys] }`, and the table's current search, filter, sort, and page ride along on the request's query string. Your route reads that query string to resolve the set, and it validates the shape so the two modes cannot be smuggled together: `records` is required for explicit and prohibited for all.

### Sharing the table with the route

The route resolves the same set the page rendered, so both build the table from one place. Put the definition in a plain factory and call it from the page and the route. There is no registry and no discovery, just one method both consumers share:

```php
namespace App\Tables;

use App\Models\User;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\SelectFilter;

final class UsersTable
{
    public static function make(): Table
    {
        return Table::make('users')
            ->query(User::query())
            ->columns([TextColumn::make('name')->searchable()])
            ->filters([SelectFilter::make('role')->options(['admin' => 'Admin', 'member' => 'Member'])])
            ->toolbarActions([
                BulkAction::make('Deactivate selected')->action(route('users.deactivate')),
            ]);
    }
}
```

The page returns the factory's table from its `content()`, and the route resolves against it. See [Pages](../15-pages.md) for the page side.

### Resolving the set

`Table` exposes the matching set with the search and filters applied and the sort and pagination excluded. `filteredQuery(Request $request): ?Builder` returns a builder you can chunk over, and `matchingKeys(Request $request): array` is the keys convenience. Because it is a builder, a large action streams rather than loading every matching row at once:

```php
public function deactivate(Request $request)
{
    $validated = $request->validate([
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
        'records.*' => ['string', 'exists:users,id'],
        'deselected' => ['array'],
    ]);

    $query = UsersTable::make()->filteredQuery($request);

    if ($validated['mode'] === 'all') {
        $query->when($validated['deselected'] ?? [], fn ($q, $keys) => $q->whereKeyNot($keys))
            ->chunkById(500, fn ($users) => $users->each->deactivate());
    } else {
        User::whereKey($validated['records'])->each->deactivate();
    }

    return back();
}
```

A non-whitelisted filter parameter or an undeclared option value on the ride-along is ignored by the resolution, the same whitelist the rendered table applies, so it cannot widen or narrow the set. The exclude keys are applied as a `whereKeyNot`, which can only shrink the set, so a fabricated one excludes nothing and needs no existence check.

## Collecting input with a bulk form modal

A bulk action can open a form modal to collect input before it runs, the same modal action mode a row or toolbar action uses. Give the bulk action a `schema()` of fields alongside its `action()`, and selecting it opens the modal instead of firing straight away.

```php
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;

BulkAction::make('Change role')
    ->action(route('users.change-role'))
    ->modalHeading('Change role')
    ->modalDescription('Set the role of the :count selected users.')
    ->modalSubmitActionLabel('Change role')
    ->schema([
        Select::make('role')->label('Role')->options(['admin' => 'Admin', 'member' => 'Member']),
    ])
```

The modal opens instantly on the schema's defaults with no round trip, and the `:count` token stays available in the modal copy, filled in on the client against the live selection. On submit, the field values are merged with the selection envelope into one request body, so your route receives the form input beside `records`, `mode`, and `deselected` and validates them together.

Because the form and the selection travel in one body, a field cannot be named `records`, `mode`, or `deselected`: that name would shadow a selection key, so it is rejected as you build the action.

```php
public function changeRole(Request $request)
{
    $validated = $request->validate([
        'role' => ['required', 'in:admin,member'],
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array', 'min:1'],
        'records.*' => ['string', 'exists:users,id'],
        'deselected' => ['array'],
    ]);

    $query = UsersTable::make()->filteredQuery($request);

    if ($validated['mode'] === 'all') {
        $query->when($validated['deselected'] ?? [], fn ($q, $keys) => $q->whereKeyNot($keys))
            ->update(['role' => $validated['role']]);
    } else {
        User::whereKey($validated['records'])->update(['role' => $validated['role']]);
    }

    return back();
}
```

A validation failure keeps the modal open with its errors, exactly as a single record form modal does, and a success closes the modal and leaves the selection in place, so a reader can run another action on the same rows. Selection aware prefill, where the form opens pre-filled from the selected records, is not offered yet: the modal opens on the schema's defaults. See [ADR-0026](../adr/0026-bulk-form-modals.md) for the decision record.

## Plain actions and the create modal

Because the toolbar takes plain actions too, a create form can live there. A plain action with an inline `->schema([...])` opens as a modal form, so a "New user" button in the toolbar completes the create, edit, and act loop without leaving the table. See [Modals and effects](../14-modals-and-effects.md) for the modal action mode.

Design rationale: [ADR-0019 Bulk actions](../adr/0019-bulk-actions.md) and [ADR-0026 Bulk form modals](../adr/0026-bulk-form-modals.md), building on [ADR-0011 Tables](../adr/0011-tables.md), [ADR-0012 Table interaction](../adr/0012-tables-search-filters-row-actions.md), and [ADR-0018 Effects and modals](../adr/0018-effects-and-modals.md).

Related pages: [Row actions](04-row-actions.md), [Searching and filtering](03-searching-and-filtering.md), [Modals and effects](../14-modals-and-effects.md).

## Selecting without a bulk action

A checkbox column normally appears because the table carries a bulk action. `selectable()` is the other way to ask for one, for a table whose dispatch path is a plain toolbar action rather than a bulk one. Pair it with `accessSelectedRecords()`, which gives an ordinary `Action` the same `{records, mode, deselected}` body a bulk action posts:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')
    ->columns([TextColumn::make('name')->label('Name')])
    ->selectable()
    ->toolbarActions([
        Action::make('Archive selected')
            ->action(route('projects.bulk-archive'))
            ->accessSelectedRecords(),
    ])
```

The two kinds of button behave differently on purpose. A bulk action is revealed by a selection and hidden without one. A plain action that carries the selection stays visible from the first paint and is merely disabled while nothing is ticked, which is what lets it sit beside a create button in the toolbar.

`accessSelectedRecords()` needs `action()`, since navigation cannot carry a selection, and it is refused on a `BulkAction`, which already carries one. Declaring `selectable(false)` on a table that has a bulk action is refused too, because that action could never be reached.

## Deciding which rows may be selected

`checkIfRecordIsSelectableUsing()` takes a record-aware closure. A row it refuses renders no checkbox at all, header select-all skips it, and it cannot be selected programmatically either:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('users')
    ->columns([TextColumn::make('name')->label('Name')])
    ->selectable()
    ->checkIfRecordIsSelectableUsing(fn (array $record): bool => $record['email'] !== 'owner@example.com')
```

The closure follows the ordinary record-aware rules, so on a `query()` table it receives the model and may type-hint it (`fn (User $user) => ...`), and on a `records()` table it receives the row array, as above.

The important half is on the server. The same closure runs again when a "select all matching" bulk action resolves its set, so a record the reader had no checkbox for is not reachable through select-all either. That is what `matchingKeys()` does for you:

```php
$keys = array_diff(
    UserResource::getTable()->matchingKeys($request),
    $validated['deselected'] ?? [],
);
```

`filteredQuery()` cannot apply the predicate: it returns an Eloquent builder so a large set can stream, and a PHP closure cannot ride a builder. Rather than hand you a query that quietly resolves rows the reader had no checkbox for, **`filteredQuery()` throws on a table that declares `checkIfRecordIsSelectableUsing()`**, and names `matchingKeys()` in the message. Every other table is unaffected, and the table's own rendering is unaffected on both, because the render reaches the filtered builder through an internal path the guard does not sit on. So on a table with a predicate, resolve through `matchingKeys()` and chunk your own work over the keys; on a table without one, `filteredQuery()` remains the streaming path.

## Restricting the selection to the current page

`selectCurrentPageOnly()` withholds the "Select all N" offer, so a selection is only ever the rows the reader can see:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('notifications')
    ->columns([TextColumn::make('title')->label('Title')])
    ->selectable()
    ->selectCurrentPageOnly()
```

## Clearing the selection after an action

The selection persists after a bulk action by default, matching Filament, so a reader can run a second action on the same rows. `deselectRecordsAfterCompletion()` is the opt-out, for an action that makes its own selection stale:

```php
use Oriel\Oriel\Schema\Components\BulkAction;

BulkAction::make('Mark as read')
    ->action(route('notifications.read'))
    ->deselectRecordsAfterCompletion()
```

Oriel clears on success only. A validation failure or a server error leaves the selection intact so the reader can retry without re-ticking. Filament clears either way; the divergence is deliberate, because a stateless resubmit with an emptied selection would post nothing.

## Reconciling the selection afterwards

A bulk action's request preserves the client's state, so unless you clear it the reader still holds the keys they submitted once the action has run. Some of those keys may no longer mean anything: a bulk delete removed the records, an action changed the very attribute the table is filtered on, or an action made a row non-selectable. The banner then counts rows the reader cannot see, and the next bulk action posts keys your handler has to discard.

`reconcileSelection()` closes that. Call it in your handler, after the work, and the survivors are sent back to the table:

```php
use App\Resources\UserResource;

public function deactivateBulk(Request $request): RedirectResponse
{
    $validated = $request->validate([
        'mode' => ['required', 'in:explicit,all'],
        'records' => ['required_if:mode,explicit', 'prohibited_if:mode,all', 'array'],
        'records.*' => ['string'],
        'deselected' => ['array'],
        'deselected.*' => ['string'],
    ]);

    User::query()->whereKey($validated['records'] ?? [])->update(['active' => false]);

    UserResource::getTable()->reconcileSelection($request);

    return back();
}
```

After the work, never before. Reconciliation resolves against the state your action left behind, so calling it first hands back the rows you were about to remove.

### What survives

A submitted key survives when the record still exists, still matches the table's current search and filters, and is still selectable under `checkIfRecordIsSelectableUsing()`. All four gates come from resolving the keys through the same path the rows were rendered through, so what the reader can select and what survives cannot disagree.

The filter gate is the point rather than a side effect. Changing the role of selected members while the table is filtered to members empties the selection, because those records genuinely left the table. That is the contract your handler can rely on: the banner reports records the reader could still tick, never a number the server did not stand behind.

In `all` mode the selection is everything matching minus an exclude list, and reconciliation prunes that list rather than clearing the selection. A key that no longer matches can never be re-included, so dropping it keeps the list from growing without bound while the reader's "all matching" selection stays exactly that.

The client REPLACES its selection with what comes back. It never merges, because anything kept beside the survivors is precisely the stale key this exists to drop.

One limitation worth knowing, because it is a property of the mechanism rather than a bug to work around. Selectability reaches the client per row, so a row the current response does not contain keeps its last known verdict. On a paginated table that means a record which became non-selectable while the reader was on another page is still shown as selectable if it was selectable when its page was last loaded. Nothing unsafe follows from it, because reconciliation and `matchingKeys()` both re-apply the predicate server side, so a stale verdict can never widen what an action actually touches. It is only ever a checkbox that looks tickable until the next load of that page.

### When not to call it

An action with `deselectRecordsAfterCompletion()` has nothing to reconcile: the client clears its own selection on that action's success. Calling it there computes a survivor set that is immediately discarded.

Filament does none of this. Its `deselectRecordsAfterCompletion()` is a full reset rather than a prune, and nothing in it re-validates a held selection against the records that still exist, so a deleted record's key stays selected indefinitely. This is one of the places Oriel goes past parity rather than matching it, and ADR-0026 records why.

## Authorizing individual records

Filament has `authorizeIndividualRecords()`, which filters the selected records before your handler runs and reports the skipped ones. Oriel does not, and will not: that method lives inside Filament's action pipeline, the code that invokes the handler. Oriel's action is a URL to a route you own, and Oriel never calls your handler, so there is no seam for the framework to filter anything on. Write it where it belongs, in your own handler:

```php
$records = User::query()->whereKey($keys)->get();

[$allowed, $denied] = $records->partition(fn (User $user): bool => $request->user()->can('deactivate', $user));

$allowed->each->deactivate();

Notification::make()
    ->title($allowed->count().' users deactivated')
    ->body($denied->isEmpty() ? '' : $denied->count().' were skipped because you cannot deactivate them.')
    ->warning()
    ->send();
```

That is the whole feature, in your code, where your policies already live.

## Processing a large selection

Filament has `chunkSelectedRecords()`, which swaps the collection your handler receives for a lazy one. Oriel has no equivalent for the same reason: it never fetches your records, so it has nothing to hand you lazily. Chunk the query yourself, which is what `filteredQuery()` returns a builder for:

```php
$query = UserResource::getTable()->filteredQuery($request);

$query->when($deselected, fn ($query) => $query->whereKeyNot($deselected))
    ->chunkById(250, function ($users): void {
        $users->each->deactivate();
    });
```

On a table with a selectability predicate, resolve through `matchingKeys()` and chunk the keys instead, per the warning above.
