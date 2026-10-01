# Global search

Global search reaches across every registered resource at once. A reader types a term, and one endpoint answers with results grouped by resource, each carrying a title, a link, and optionally a line of details.

Filament puts this behind a Panel. Oriel has no Panel (see [Extending](09-extending.md) for why the app shell stays with your Inertia layout), so the two halves it owns are separated here: a REGISTRY that says which resources are searchable, and a ROUTE you register yourself. Nothing in Oriel claims a URL namespace or renders an app shell on your behalf.

## Making a resource searchable

A resource joins global search by declaring the attributes the term runs against. That declaration is the opt-in: a resource with no searchable attributes never appears in results, and never runs a query. The one default is the record title: a resource that declares `$recordTitleAttribute` (see [The record title](16-resources.md#the-record-title)) searches that attribute and titles each result with `getRecordTitle()` until it declares attributes or a result title of its own.

```php
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Resources\Resource;

final class UserResource extends Resource
{
    protected static ?string $model = User::class;

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'team.name'];
    }
}
```

A dot path crosses one relationship and compiles to a `whereHas`, so `team.name` searches the related team's name. Everything else is a `like` against the resource's own table.

Terms are split on whitespace and AND-ed, matching table search (see [Searching and filtering](10-tables/03-searching-and-filtering.md)). Searching `nova platform` returns records matching both words, not either. The same divergence recorded there applies here: Filament runs a CSV-aware tokenizer and supports a quoted phrase, and Oriel splits on whitespace only.

## Registering resources

Resources are discovered from `config/oriel.php`:

```php
// config/oriel.php
return [
    'search' => [
        'path' => app_path('Resources'),
        'namespace' => 'App\\Resources',
        'resources' => [],
    ],
];
```

Discovery scans that directory for concrete `Resource` subclasses. Abstract bases and unrelated classes sitting beside them are skipped rather than refused, because a directory scan sees whatever you put there.

Listing anything in `resources` SHORT CIRCUITS discovery, and the searchable set becomes exactly what the list says:

```php
// config/oriel.php
return [
    'search' => [
        'resources' => [
            App\Resources\UserResource::class,
            App\Resources\ProjectResource::class,
        ],
    ],
];
```

Use the list when you want the searchable set visible in your own configuration rather than implied by a folder. Every entry is validated when the list is read, and a class that is not an Oriel resource is refused with a message naming it.

## Registering the endpoint

Oriel does not register the route. You do, from your own routes file, inside whatever middleware group should guard it.

```php
use Oriel\Oriel\Search\OrielSearch;

Route::middleware(['web', 'auth'])->group(function () {
    OrielSearch::routes();
});
```

`OrielSearch::routes()` takes an optional path and defaults to `oriel/search`. It returns the route, so you can chain onto it. Registration must run where `route:cache` can see it, which a routes file satisfies and a service provider boot does not.

## Mounting the search field

The search field is a host-mounted component, like the toaster and the modal host. Mount it once in your persistent layout, not on a page: a search box that dies with its page is not global search.

```vue
<script setup lang="ts">
import { OrielGlobalSearch } from '@oriel/vue3';
</script>

<template>
    <header>
        <OrielGlobalSearch url="/oriel/search" />
    </header>
</template>
```

### Props

| Prop | Default | What it does |
| --- | --- | --- |
| `url` | required | The endpoint you registered. |
| `label` | `"Search"` | The input's accessible name. |
| `placeholder` | `"Search…"` | The input's placeholder. |
| `keyBindings` | `[]` | Opt-in open shortcuts, for example `['meta+k', 'ctrl+k']`. |
| `suffix` | none | A hint drawn inside the trailing edge of the field. |
| `keyBindingSuffix` | `false` | Derive that hint from the first key binding instead of naming it. |
| `debounceMs` | `500` | How long a term settles before a request leaves. |
| `emptyMessage` | `"No search results found."` | Shown when a term matched nothing. |
| `loadingMessage` | `"Searching…"` | Shown while a request is in flight, and announced. |
| `class` | none | Merged onto the wrapper. |

There is no keyboard shortcut by default, which is Filament's own default too. Pass `keyBindings` to claim one. A host-mounted component that seized a global shortcut uninvited would collide with whatever your application already binds.

### The shortcut hint

`suffix` draws whatever you give it inside the trailing edge of the field. `keyBindingSuffix` fills the same slot from the first entry in `keyBindings`, so a field that already claims a shortcut can advertise it without you writing it twice.

```vue
<OrielGlobalSearch url="/oriel/search" :key-bindings="['meta+k', 'ctrl+k']" key-binding-suffix />
```

An explicit `suffix` wins over a derived one, which is how Filament behaves too, since both of its methods write the same property and the last call on the chain is the one that survives.

The hint is rendered for the machine the reader is on. On a Mac it uses the platform's glyphs, so `meta+k` reads `⌘K`; elsewhere it names the keys, so `ctrl+k` reads `Ctrl+K`. Filament resolves this on the server by looking for three substrings in the request's User-Agent, and renders nothing at all when it finds none of them. A renderer can simply ask the machine it is running on, which is right behind a proxy that rewrites the header and right for readers Filament's three checks miss. Filament also uppercases the whole string, so its own output is `CTRL+K` and `⌘+K`; neither is how the platform itself writes a shortcut, so this is a deliberate divergence rather than a port.

The hint is decorative and is hidden from assistive technology. The shortcut it names reaches a screen reader through `aria-keyshortcuts` on the field, which is present whenever `keyBindings` is, with or without a hint drawn. Filament paints its suffix as loose visible text with no relationship to the field at all, so a reader who cannot see it is never told the shortcut exists.

### Keyboard and screen readers

The field implements the ARIA combobox pattern: arrow keys move a cursor through results across group boundaries and wrap at both ends, Enter opens the active result, the first Escape closes the panel and a second clears the term, and the result count is announced in a live region. Filament's own field has none of this, and the divergence is recorded in ADR-0052.

The popup is a grid rather than a list, which gives it a second axis. Left and right walk the cells of the active row (the result itself, then each of its actions) and wrap inside that row rather than rolling into the next record. That axis is opt-in: with no cursor in the popup, left and right are ordinary text-editing keys and the caret moves normally, so a reader who never uses result actions never loses a key. See "Actions on a result" below.

## Controlling what a result says

```php
public static function getGlobalSearchResultTitle(Model $record): string
{
    return $record->name;
}

public static function getGlobalSearchResultDetails(Model $record): array
{
    return ['Team' => $record->team->name, 'Role' => $record->role];
}
```

Details are optional. A resource that declares none produces results carrying a title and a link only.

By default a result links to the resource's view page, falling back to its edit page, and a record the resource cannot route to is dropped from the results rather than rendered as a dead row. Override `getGlobalSearchResultUrl()` to send a result somewhere else; returning `null` drops it.

## Actions on a result

A result can carry its own actions, drawn beside it in the popup.

```php
use Oriel\Oriel\Search\GlobalSearchResultAction;

public static function getGlobalSearchResultActions(Model $record): array
{
    return [
        GlobalSearchResultAction::make('Edit')
            ->url(static::getUrl('edit', ['record' => $record->getKey()]))
            ->icon('type'),
        GlobalSearchResultAction::make('Archive')
            ->action(route('projects.archive', ['project' => $record->getKey()]))
            ->icon('octagon-x')
            ->color('danger'),
    ];
}
```

An action either navigates or mutates, and the two are mutually exclusive.

`url()` navigates. It renders a real anchor with a real `href`, so a reader can middle-click it or copy the link.

`action()` mutates. It renders a button that posts to the endpoint (POST unless `method()` says otherwise) without navigating anywhere. The request goes through the same client every visit uses, so it carries the CSRF token automatically. Your endpoint should answer JSON, and it can return an `oriel` bag to raise a notification, because a request that navigates nowhere produces no response for a flashed notification to ride on.

```php
public function __invoke(Request $request, Project $project): JsonResponse
{
    $project->forceFill(['archived_at' => now()])->save();

    return response()->json([
        'oriel' => ['notifications' => [
            Notification::make()->title('Project archived')->success()->toArray(),
        ]],
    ]);
}
```

Declaring an action with neither `url()` nor `action()` throws, because clicking it could not do anything. Declaring both throws too.

### What an action can say

Beyond the label and the destination: `icon()`, `iconPosition()`, `iconSize()`, `color()`, `size()`, `weight()`, `badge()`, `badgeColor()`, `badgeSize()`, `tooltip()`, `disabled()`, `hiddenLabel()` and `openUrlInNewTab()`.

`hiddenLabel()` hides the label visually and never drops it, so an icon-only action still says what it does to a screen reader.

The three size setters take a five step vocabulary (`xs`, `sm`, `md`, `lg`, `xl`), as either an enum case or its string: `Size::ExtraLarge` and `'xl'` mean the same thing. This is a separate vocabulary from the four step one that columns and entries use, and the split follows Filament, which also keeps action sizes and display sizes in different enums. `size()` and `badgeSize()` match Filament's own action vocabulary exactly. `iconSize()` is one step short of it, because Filament types that one on a third enum with a sixth step (`2xl`), which Oriel does not carry yet; the shortfall is recorded in ADR-0078 rather than hidden.

### What a result action does not have

A result action is not a form and cannot open one. There is no `requiresConfirmation()`, no `schema()`, no modal: the popup closes the moment a reader picks something, and a confirmation dialog would have nowhere to live. An action that needs a confirmation belongs on the record's own page, where the full action vocabulary is available.

## Scoping, and the mistake to avoid

Global search runs `getGlobalSearchEloquentQuery()`, which defaults to the model's own query limited to the keys the resource's list table selects, so a record the list scopes out is not a search result that then 404s on open. A table fed by `records()` has no query, and the default is the model's own. A table query with a `limit()` or `offset()` is refused with a message naming this method, since a limited list cannot say which records may be searched.

**This is the seam to get right.** The endpoint reaches across every registered resource in one request, so a resource that widens its search query exposes rows of that model to anyone who can reach the endpoint, whatever the resource's own pages do. The table's scope applies by default, the same way it applies to opening a record; an override replaces it, so keep the scope when you add to the query.

```php
public static function getGlobalSearchEloquentQuery(): Builder
{
    return parent::getGlobalSearchEloquentQuery()
        ->where('team_id', auth()->user()->team_id)
        ->with('team');
}
```

There are two independent controls, and they answer different questions:

- `canGloballySearch()` is the coarse gate. It returns true when the resource declares searchable attributes and has not been switched off. Override it to fail closed for a whole resource, per request:

  ```php
  public static function canGloballySearch(): bool
  {
      return parent::canGloballySearch() && auth()->user()?->can('viewAny', User::class);
  }
  ```

- `getGlobalSearchEloquentQuery()` is the row-level scope, above.

Oriel resources carry no authorization layer of their own, so neither is inferred from a policy the way Filament's is. Both are yours to write, and the middleware on the route you registered is the outermost of the three.

## Searching for a wildcard character

A term's `LIKE` wildcards are escaped and the escape is declared on the comparison, so a reader typing `%` finds the records containing a percent sign rather than every record. This is the same compiler a table's own search uses, on the plain attributes and through the dotted relationship paths alike. See [Searching for a percent sign](10-tables/03-searching-and-filtering.md#searching-for-a-percent-sign).

## Limits and ordering

Each resource contributes at most 50 results, set per resource:

```php
protected static int $globalSearchResultsLimit = 20;
```

The limit is enforced on the server and cannot be raised from the request. It is applied before unroutable records are dropped, so a resource whose records mostly have no URL returns fewer rows than its limit. That is Filament's order too.

Groups appear ordered by `getGlobalSearchSort()`, then by class name, so the order is stable rather than dependent on how the filesystem happened to list your resources:

```php
protected static ?int $globalSearchSort = -1;
```

## Eager loading

`modifyGlobalSearchQuery()` runs after the term constraints and before the limit, which is where to eager-load anything the details read:

```php
public static function modifyGlobalSearchQuery(Builder $query, string $search): void
{
    $query->with(['team', 'role']);
}
```

## What is not here

Filament can attach a per-action keyboard shortcut to a result action. Oriel does not, and the reason is ambiguity rather than absence: one action is rendered once per visible result, so a shortcut naming it names several controls at once with nothing to choose between them.

Filament's result actions also carry a handful of members that describe its own runtime rather than the link: binding the control to a form (`form`, `formId`), an HTML `submit` type, and a toggle for Livewire's loading treatment. None of them has anything here to point at. Two more are absent because Oriel already has the behaviour: every Inertia navigation is a client-side visit, so there is no non-SPA mode to opt out of, and whether a control is an anchor or a button is derived from `url()` versus `action()` rather than authored, so it cannot contradict itself.

ADR-0078 lists all of this member by member. Earlier versions of this page said Oriel would never port result actions at all, on the grounds that Filament's callback hands you a live component instance. That was simply wrong about Filament, which is worth stating plainly rather than quietly deleting: `getGlobalSearchResultActions()` is an ordinary static method receiving only the record, and Filament's search component is not action-bound at all. What actually blocked the port was Oriel's own markup, and ADR-0078 changed it.
