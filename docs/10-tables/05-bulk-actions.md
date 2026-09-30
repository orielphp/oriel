# Bulk actions

A bulk action operates on the rows a reader selects. Add one and the table grows a selection checkbox column, a per page select all, and a toolbar that reveals the action once a selection exists. Firing it posts the selected row keys to your route, which does the work and redirects back. A ticked row is painted with a light fill and an edge on its leading cell, as Filament's is, so a selection stays visible after the pointer moves away.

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

Bulk actions can also be gathered into a group. An `ActionGroup` of bulk actions collects behind the same "Bulk actions" menu, and a group nested inside it becomes a submenu, the same nesting reading that [grouped actions](../06-actions.md#nesting-a-group-as-a-submenu) use, including `dropdown(false)` to flatten one into the parent menu instead. Depth is not capped here either.

## Handling the submission

A bulk action posts to its route as an ordinary form submission carrying two fields: `records`, the array of selected row keys, and `mode`, which is `explicit` when the reader ticked rows and `all` when they took "Select all N" (see [selecting all matching records](#selecting-all-matching-records) for that mode's body and how to resolve it). The route below handles explicit mode only, and refuses `all` at the validator rather than mis-resolving it. Your route validates every key and never trusts the client: only keys travel, never row data, so each key is checked against a real, authorized record exactly as you would treat any request parameter.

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

A table that offers "Select all N" needs both modes, and then you stop resolving them by hand: `selectedKeys()` answers for either mode in one call, described under [resolving both modes in one call](#resolving-both-modes-in-one-call).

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

### Resolving both modes in one call

The branch above is the shape a large action wants, because it streams. When the selection is a modest size, `selectedKeys(Request $request): array` answers the whole question in one call and handles both modes for you:

```php
public function deactivate(Request $request)
{
    $keys = UsersTable::make()->selectedKeys($request);

    User::whereKey($keys)->each->deactivate();

    return back();
}
```

Prefer it over resolving the two modes yourself, because the two are easy to hold to different standards. In `all` mode the keys come from `matchingKeys()`, so they are already gated by the search, the filters and `checkIfRecordIsSelectableUsing()`. In `explicit` mode the posted list is a claim the client makes, and validating it with `exists:` proves only that those rows exist. It does not prove they match what the reader was looking at, nor that the reader had a checkbox to tick for them. `selectedKeys()` holds an explicit list to the same four gates as an `all`-mode one, returns the keys in the order they were claimed with duplicates dropped, and reads a missing or unrecognised `mode` as `explicit`, which is the narrower answer.

It reads the envelope through `input()`, so the same call serves a bulk action's POST body and the prefill GET below.

One exception is deliberate: on a table that declares `deselectAllRecordsWhenFiltered(false)`, the reader's selection is meant to survive a filter change, so the search and filter gates are skipped and only existence and selectability apply. Re-gating there would resolve a handful of keys for a banner honestly counting many more. Filament v5 makes the same choice at the same place.

You still validate the payload. `selectedKeys()` decides which records are selected; it does not decide whether the request is well formed or whether this user may act on them.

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

A validation failure keeps the modal open with its errors, exactly as a single record form modal does, and a success closes the modal and leaves the selection in place, so a reader can run another action on the same rows.

### Prefilling the form from the selection

By default the modal opens on the schema's defaults with no round trip. Add `prefill()` and it opens on values read from the selected records instead, the same opt-in marker a row action uses:

```php
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\Fields\Select;

BulkAction::make('Change role')
    ->action('/members/change-role')
    ->modalHeading('Change role')
    ->modalDescription('Change the role of the :count selected members.')
    ->prefill('/members/change-role/prefill')
    ->schema([
        Select::make('role')->label('Role')->options(['member' => 'Member', 'admin' => 'Admin']),
    ])
```

The client fetches that URL with a GET before the modal opens, carrying the selection envelope in the query string (`mode=explicit` with one `records[]` per key, or `mode=all` with one `deselected[]` per exception) alongside the table's own search and filter parameters. So the endpoint receives exactly what a bulk POST receives, and resolves it the same way:

```php
public function changeRolePrefill(Request $request)
{
    $keys = UsersTable::make()->selectedKeys($request);

    $roles = User::whereKey($keys)->distinct()->pluck('role');

    // One shared value is worth prefilling. Several are not, so the key is
    // omitted and the field opens on its own default.
    return response()->json($roles->count() === 1 ? ['role' => $roles->first()] : []);
}
```

That last line is the whole contract for records that disagree. Oriel does not merge anything on your behalf: the endpoint decides, and **a key it omits leaves that field at its own default**, which for most fields is empty. So "these records share a value" is expressed by returning the key, and "they do not" by leaving it out. Filament resolves this the same way, by handing your `fillForm()` closure the selected records and no merging rule at all.

Notes on the transport. The bare `prefill()` marker fetches the action's own URL, so a single route can serve both the GET and the POST if it content-negotiates; a string, as above, fetches that URL instead. In `all` mode the request stays small however many rows are selected, because the selection is described by its exceptions. In `explicit` mode the URL grows with the list, and a selection large enough to exceed what your server accepts gets rejected, which the modal reports as an ordinary failed prefill rather than opening on stale values.

Since the modal opens on values the server chose, `keepOpen()` on a prefilled bulk action returns the form to those values after each successful submit rather than emptying it.

See [ADR-0026](../adr/0026-bulk-form-modals.md) and [ADR-0050](../adr/0050-bulk-prefill-and-action-group-submenus.md) for the decision records.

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

`selectCurrentPageOnly()` withholds the "Select all N" offer and keeps a grouped heading's checkbox on the page, so a selection is only ever the rows the reader can see, as Filament's does (see [grouping](11-grouping.md#selecting-a-group)):

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('notifications')
    ->columns([TextColumn::make('title')->label('Title')])
    ->selectable()
    ->selectCurrentPageOnly()
```

## Capping how many records may be selected

`maxSelectableRecords()` bounds a selection. Without it, `mode: 'all'` is unbounded by design: it means every matching record, however many that is. What a request claims is bounded separately: a list of more than 10,000 keys (the selected records, the exclude list, a reorder, or the record ids of an attach) is refused with a 413 before any query, which a selection made in the interface reaches only on a table that lets the reader show more than 10,000 rows on one page (`paginated([... 'all'])`) and ticks or unticks the whole page.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('collaborators')
    ->columns([TextColumn::make('name')->label('Name')])
    ->selectable()
    ->maxSelectableRecords(2)
```

**In the browser.** A checkbox that would take the selection past the cap is disabled, and its accessible name and tooltip say the limit is reached rather than leaving the reader to guess. Select all on this page is refused all or nothing rather than ticking as many as fit, and the cross page "Select all N" offer is withheld once the matching set is larger than the cap, because an offer whose label promises more than it can deliver is worse than no offer. Unticking is always allowed, so a reader who overshoots is never stuck. Filament disables the same controls and says nothing at all about why; that difference is deliberate.

**On the server, in two places, and both matter.** `selectedKeys()` throws a `LogicException` if the resolved list exceeds the cap. So does `filteredQuery()`, which is the seam the streaming pattern below goes through. Two sites rather than one because those are two independent ways to resolve a selection, and a cap on only the first would leave the large selections the cap exists for unbounded.

Neither is an error you should ever see: the client refuses the click first, so a request that reaches them bypassed the interface. Treat them as you would any other broken contract.

`filteredQuery()` also carries the cap as a `limit()` on the builder it returns. That is Filament's own mechanism, and on its own it is not enough — which is worth knowing if you are matching Filament's behaviour exactly. `chunkById()` honours a builder's existing limit; `lazyById()` replaces it, so a limit alone is silently discarded by the very iterator Filament's `chunkSelectedRecords()` uses. The refusal above is what makes the cap hold whichever iterator you reach for.

The cap takes a closure, so it can depend on the request or the current user.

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

Filament has `authorizeIndividualRecords()`, which filters the selected records before your handler runs and reports the skipped ones. Oriel does not, and the reason is narrower than it used to be stated here. It is not that Oriel can never invoke your code: since ADR-0068 a form's `authorizeSaveUsing()` closure is invoked server side at one named position on the non-navigating write, so the capability to run an author closure inside a boundary demonstrably exists. What is absent is a BULK pipeline, the per record loop over a selection, because a bulk action is a URL to a route you own and Oriel never fetches your records to loop over. Write it where it belongs, in your own handler:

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

Filament reaches the same outcome one step earlier, and the mechanics are worth knowing if you are porting a handler across. `authorizeIndividualRecords()` is declared on `Action` itself and takes a Gate ability (a string or an enum) or a closure. The filter does not run as a pipeline step you can see: it runs while Filament resolves the arguments of your own `action()` closure, so naming a parameter `$records` or `$selectedRecords` is what triggers it. The consequence is that there is no way to opt out and still receive the selection, and the count of what was filtered is what Filament's automatic notification later reads to decide whether the action succeeded. When you write the loop yourself you own that arithmetic too, which is why the snippet above counts both sides before it raises anything.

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

`chunkById()` and `lazyById()` are both Laravel builder methods and either will do here. Filament's own `chunkSelectedRecords($size = 100)` uses `lazyById()`, so if you are matching its behaviour exactly, reach for that one and iterate the resulting `LazyCollection`. The default chunk size on Filament's side is 100 rather than the 250 above, which is a taste rather than a rule.

The `whereKeyNot()` above is not an invention either. Filament resolves an all-mode selection the same way, branching on its own tracking flag between `whereKeyNot($deselected)` and `whereKey($selected)`, which is the except-list shape ADR-0022 elected for Oriel independently.
