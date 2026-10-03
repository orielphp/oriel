# Saved views

A saved view is a named table state your readers can pick from a control beside the table. It stores the sort, search, filters and page size they were looking at, so "Unverified members" or "Q3 finalists" becomes something they select rather than something they rebuild.

Oriel draws the picker, captures the state, and validates every write. Your application owns the storage: a table, a model and two routes. That split is the same one the cell edit, the record reorder and the non-navigating form save use, and it is what keeps a view an ordinary record you can query, back up and share.

## Listing a reader's views

Pass the views you loaded to `savedViews()`. Each one is a `SavedView` carrying a key, a label and the parameters your application stored for it.

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView;

Table::make('members')
    ->columns([TextColumn::make('name'), TextColumn::make('email')])
    ->savedViews([
        SavedView::make('7', 'Unverified members')
            ->parameters(['filter' => ['verified' => ['value' => '0']]]),
    ]);
```

The key identifies the view in the URL that applies it, so it must be a non-empty string with no brackets, ampersands or equals signs. A record's primary key cast to a string is the natural choice.

## Storing the parameters your application never has to understand

You do not build the `parameters()` array by hand. When a reader saves a view, the boundary hands you a canonical array; you store it and hand the same thing back on the next render.

```php
use Oriel\Oriel\Schema\Configurations\SavedView;

$captured = $table->validateSavedView($request);

SavedView::make((string) $record->id, $record->label)
    ->parameters($record->parameters);
```

Only six state families are ever stored: `sort`, `group`, `search`, `column_search`, `filter` and `per_page`. Anything else is refused when you construct the view, which turns a storage mistake into an error you see immediately. The page number is deliberately absent, because a view pointing at page 2 of a result set that has since changed means nothing, and applying a view returns to the first page.

## Marking a view as shared

`shared()` tells readers that other people can see this view, so deleting it reads as the different act that it is.

```php
use Oriel\Oriel\Schema\Configurations\SavedView;

SavedView::make('12', 'Team-wide review')
    ->parameters(['sort' => 'name'])
    ->shared();
```

The flag is descriptive. Who may change a shared view is your authorization closure's decision, described below, and keeping the two separate is deliberate.

## Applying one view automatically on arrival

`default()` marks the one view that applies when a reader opens the page with no table state of their own. It is how you give someone the list they always want without asking them to pick it every time.

```php
use Oriel\Oriel\Schema\Configurations\SavedView;

SavedView::make('7', 'Unverified members')
    ->parameters(['filter' => ['verified' => ['value' => '0']]])
    ->default();
```

Only one view may be the default. Two would leave the choice to ordering, so a second one refuses at construction. A reader who arrives with any state of their own, even a page number, gets what they asked for instead.

## Carrying a reader's column layout

A view may also remember which columns were visible and in what order, through `columns()`.

```php
use Oriel\Oriel\Schema\Configurations\SavedView;

SavedView::make('9', 'Just the essentials')
    ->parameters(['sort' => 'name'])
    ->columns(['avatar', 'name', 'email'], hidden: ['email']);
```

Column layout normally lives in the reader's own browser storage (see [Column manager](06-column-manager.md)), and that stays true. A view is the opt-in way to attach a copy of it to something named and shareable. When a reader applies a view that carries a layout, that layout wins and becomes their stored layout, so the two never disagree afterwards.

A view records the reader's choices and never the screen's. A column that a [breakpoint takes off](15-responsive-tables.md) is not in a view's hidden list unless the reader also switched it off, because a view travels to another reader on another screen, and a column hidden because one screen was narrow would arrive hidden on a wide one.

Calling `columns([], [])` is not the same as leaving it out. Passing two empty lists means "use the columns as declared", which is how a view resets a reader's customisation. Leaving it out means the view says nothing about columns and the reader keeps theirs.

## Letting a reader save the view they are looking at

`saveViewUsing()` declares where the picker's "Save current view" posts.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Components\Table;

Table::make('members')
    ->saveViewUsing('/saved-views')
    ->authorizeSavedViewsUsing(fn (?User $viewer): bool => $viewer !== null);
```

The client posts the name the reader typed, with the table's live query string travelling on the URL. Your controller then asks the table what to store.

```php
public function store(Request $request): RedirectResponse
{
    $validated = $request->validate(['label' => ['required', 'string', 'max:60']]);

    $captured = $table->validateSavedView($request);

    SavedView::create([
        'user_id' => $request->user()->id,
        'label' => $validated['label'],
        'parameters' => $captured['parameters'],
        'columns' => $captured['columns'] ?? null,
    ]);

    return back();
}
```

`validateSavedView()` captures the state through the table's own resolvers, so what you store is already whitelisted: a sort naming a column nobody marked `sortable()`, a filter nobody declared, or a page size you never offered cannot reach your database. It also bounds the column layout the client sent to columns this table actually declares. A column order that would split a [column group](02-columns.md#grouping-columns-under-a-heading) is refused with a validation error on `columns.order`, since a group is one unbroken run and the reader's own layout never splits one. The order is judged the way the renderer will read it, with a column it leaves out seated beside the last present member of its own group and any other added at the end, so a short order keeps its groups and an order that explicitly separates a group's members is the one refused. A key that names no column, a group's label, and a repeated key are dropped as before, and a column your own `hidden()` condition took away is neither stored nor named in the error.

It captures the RESOLVED state rather than the reader's raw parameters, which is worth knowing: a view saved while a table's `defaultSort()` was one thing records that sort, so the view keeps showing what it showed even if you change the default later.

The name is yours to validate. Oriel does not check it, because your application is the validation authority for ordinary user input, and a name is ordinary user input.

## Saying who may save and delete

A table that declares a save or delete endpoint must also say who may use it, through `authorizeSavedViewsUsing()` or `savedViewsWithoutAuthorization()`. Declaring neither refuses to serialize, so an unguarded write can never be mistaken for one that needed no guard.

```php
use App\Models\User;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Configurations\SavedView;

Table::make('members')
    ->saveViewUsing('/saved-views')
    ->deleteViewUsing('/saved-views/{key}')
    ->authorizeSavedViewsUsing(function (?User $viewer, ?SavedView $configuration): bool {
        if ($viewer === null) {
            return false;
        }

        return $configuration === null || $viewer->ownsView($configuration->key());
    });
```

The closure receives `$viewer`, `$configuration` and `$request` by name. `$configuration` is the view being deleted, and it is `null` when a view is being created, which is what lets one closure answer both questions. **Anything other than a literal `true` refuses**, so a closure that answers `null` for a signed-out reader fails closed on its own rather than depending on you remembering to handle that case.

The `{key}` in the delete URL is a placeholder the client substitutes with the view's own key, the same convention a modal prefill URL uses. If you build the URL with `route()`, generate it with a sentinel and swap the sentinel for `{key}`, because a router cannot emit a literal brace.

Deletion goes through `validateSavedViewDeletion()`, which resolves the key against the views this table actually served before asking your closure, so the endpoint cannot be pointed at somebody else's view.

```php
public function destroy(Request $request, string $key): RedirectResponse
{
    $view = $table->validateSavedViewDeletion($request, $key);

    SavedView::query()->whereKey($view->key())->delete();

    return back();
}
```

## Loading only the views a reader should see

Oriel serves whatever list you pass it, so scoping is yours. A reader's own views plus everything shared is the usual rule.

```php
public function scopeVisibleTo(Builder $query, string $tableKey, ?User $viewer): Builder
{
    return $query
        ->where('table_key', $tableKey)
        ->where(fn (Builder $scoped) => $scoped
            ->where('shared', true)
            ->when($viewer !== null, fn (Builder $owned) => $owned->orWhere('user_id', $viewer?->getKey())))
        ->orderBy('label');
}
```

## What happens when a view outlives the thing it names

A view stored last quarter can name a column you have since renamed, a filter you removed, or an option that no longer exists. Applying it does not fail, and it does not silently pretend to work either.

Every part of the view that still resolves is applied, and every part that does not is skipped and reported to the reader above the table: "Parts of "Legacy scoring view" no longer apply and were skipped: sorting." A view whose key names nothing at all says so too, rather than quietly showing something else.

This follows the same rule the rest of table state has always followed. A link carrying a sort for a column that is not sortable falls back to the table's own order rather than erroring, and a stored view is treated the same way, with the one addition that a reader who chose a view BY NAME is told when it is not doing what its name says.

One limit is worth stating plainly. A filter that loads its options from a URL has no complete list for the server to check against, so a stored value for one of those cannot be reported as stale. It simply matches nothing.

## Filament differences

Filament v5 has no saved views. It has session persistence instead, five opt-in flags plus column state that persists by default, and it never tells a reader when a persisted value has stopped applying.

Oriel does not offer that session persistence, and a default view is the answer in its place: it is addressable, shareable and visible, where a session copy is none of the three. What Oriel deliberately does not do is write your state back on every change, because that is a second, invisible source of truth for values the URL already carries.

## Design rationale

[ADR-0069](../adr/0069-saved-views-and-session-persistence.md) records what a view is, the drift contract above, and why column layout rides its own key. [ADR-0025](../adr/0025-column-manager.md) and its 2026-08-21 amendment record the column-layout half. [ADR-0011](../adr/0011-tables.md) is the URL dialect a view stores, and [ADR-0068](../adr/0068-non-navigating-writes.md) is the authorization discipline the closure above follows.

Related: [Column manager](06-column-manager.md), [Searching and filtering](03-searching-and-filtering.md), [Tables getting started](01-getting-started.md).
