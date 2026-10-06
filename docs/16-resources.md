# Resources

A resource serves a model's List, Create, and Edit screens from one class. You declare the model, the form, the table, and the two FormRequest classes that validate mutations, and the package provides the routes, the pages, the record binding, the prefilled edit form, and the redirect and notification ceremony around store, update, and destroy. A resource is pure composition over the builders you already know: it emits only existing nodes, so nothing changes on the wire and nothing changes in the renderer. A [page](15-pages.md) is a screen as a class; a resource is pages, composed.

## Anatomy

```php
namespace App\Resources;

use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $storeRequest = StoreProjectRequest::class;

    protected static ?string $updateRequest = UpdateProjectRequest::class;

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label('Name')->required(),
            Select::make('status')->options(['planned' => 'Planned', 'active' => 'Active'])->default('planned'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(Project::query())
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('status')->badge(),
            ]);
    }
}
```

`$model` is required. The `form()` and `table()` methods receive a builder the page has already configured (the form arrives with its action, method, and submit label set; the table arrives as `Table::make()` with the resource slug as its id), and your job is only to declare fields, layout, and columns. The one authored `form()` serves both Create and Edit, which is the point: the Edit page fills it from the record afterwards, so there is no second form to keep in sync.

There is no command that generates a resource. The class above is the whole starting point: `$model`, `form()` and `table()`, a dozen lines before you list your own fields and columns, and a generator would only write those same lines from the model's columns.

## Routes and URLs

Register the routes from a routes file, inside whatever middleware group should own these screens. Middleware, authorization, and everything else route level stays plain Laravel on your side.

```php
// routes/web.php
use App\Resources\ProjectResource;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    ProjectResource::routes();
});
```

This registers the named routes `{slug}.{index,create,store,edit,update,destroy}`, one set per declared page (see "Resources with modal editing" below for the index-only shape), with paths under the slug (pass a prefix to change the path without changing the names, for example `ProjectResource::routes('admin/projects')`). The slug derives from the class name (`ProjectResource` becomes `projects`) and is overridable with `protected static ?string $slug`. Registration must run when `route:cache` does, which a routes file satisfies; registering from a service provider's `boot()` would be silently skipped once the route cache is active. The parameter names `record` and `resource` are reserved on resource routes.

The mutation routes are bound whether or not an action points at them, because the action that reaches a route lives on a table or page the resource cannot see. The write routes ask the model's policy before they write (see "Authorizing a resource"), and route middleware owns who may reach the rest. A resource that draws no delete, restore or force delete action can leave the route unbound with `ProjectResource::routes(except: ['destroy', 'restore', 'forceDelete'])`, and `getUrl()` style helpers then have nothing to point at. An unknown name is refused at registration.

Pages link to each other through `getUrl()`, so nothing hardcodes a path:

```php
use App\Resources\ProjectResource;

$index = ProjectResource::getUrl();
$create = ProjectResource::getUrl('create');
$edit = ProjectResource::getUrl('edit', ['record' => $project]);

return redirect($edit);
```

## The FormRequest contract

Validation stays yours, in ordinary FormRequest classes, exactly as on a hand wired form (see [Forms](05-forms/01-getting-started.md)). Filament has no FormRequest concept, so `$storeRequest` and `$updateRequest` are Oriel naming: one class per mutation route, named for the route it guards. The store and update handlers resolve your class through the container, which runs `authorize()` and `rules()` exactly as controller injection does. A failure takes Laravel's standard redirect back with the error bag, and errors land under each field by name, the same single key contract every Oriel form uses. `routes()` throws at registration when a mutation route would ship without its request class, so a missing class fails at boot rather than at first submit. The guard is scoped to the routes actually registered: an index-only resource (below) requires neither request class.

The create page renders its form with the `create` operation and the edit page with `edit` and the record it edits, so `visibleOn()`, `hiddenOn()`, `$operation` and `$record` answer the way they do in Filament. A request that composes its rules from the form ([`ComposesSchemaValidation`](05-forms/07-validation.md#composing-rules-from-the-schema)) validates against the same pair: the store and update handlers put them on the request before resolving it, so a create-only field is excluded on update and `Rule::unique(...)->ignore($record)` sees the record being saved. An operation or record your own `schema()` sets is kept. The view and edit pages hand their header actions the page's record too.

A `live()` field validates on blur with a Precognition request to the form's own store or update route. The handler answers it the way Laravel's `HandlePrecognitiveRequests` middleware would, judging only the fields asked about and writing nothing, and those routes exclude that middleware, whose dispatcher would answer without validating.

## Hooks

The mutation handlers wrap your data in overridable hooks on the resource, with Filament v5's names and default behavior:

```php
class ProjectResource extends Resource
{
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        $data['owner_id'] = auth()->id();

        return $data;
    }
}
```

On store, `mutateFormDataBeforeCreate(array $data): array` runs on the validated data, then `handleRecordCreation(array $data): Model` creates the record (the default is `::create($data)`). On update, `mutateFormDataBeforeSave(array $data): array` runs, then `handleRecordUpdate(Model $record, array $data): Model` persists (the default is `$record->update($data)`). On success the handler flashes a notification (the v5 literals `Created`, `Saved`, and `Deleted`) and redirects: create lands on the new record's edit page, update and destroy land on the index. A validation failure never reaches the hooks.

The list table's [export actions](23-exports.md) post to an export route the resource registers beside its others, so an `ExportAction` in `table()` needs no `action()`.

Record resolution has its own hook: `resolveRecord(int|string $key): Model` resolves the `{record}` route parameter, defaulting to `findOrFail` on the model, so a missing record 404s exactly like implicit binding. By default it looks the record up through your list table's own `query()` and `modifyQueryUsing()` scopes, given `isResolvingRecord` as true, so a row the list does not draw is a 404 on the edit, update and delete routes as well. A table fed by `records()` has no query, and its resource binds through the model. The table's query is used only to say which keys may be opened, so a join, a column list or an `orWhere` in it cannot change which record is bound; a query with a `limit()` or `offset()` is refused, and you override `recordRouteBindingQuery()` there. Override it for a custom key column or soft delete handling.

## Filling the form from the record

The Edit page prefills the authored form with `Form::fill(array $state)`, mapping state onto field defaults by name. The state is the record's `attributesToArray()` (so model casts apply) passed through the overridable `mutateFormDataBeforeFill(array $data): array`. The mapping is compound aware per the field shapes: scalars fill text, select, radio, and boolean fields, a date instance formats to the ISO wire shape, a list fills a tags or checkbox list field, and an associative array fills a key value field. A `null` value is skipped, a key matching no field is ignored, and a value whose shape does not fit its field is ignored, because record state legitimately carries ids, timestamps, and columns the form does not show. Give date columns an explicit format cast so the state arrives in the wire shape:

```php
class Project extends Model
{
    protected function casts(): array
    {
        return [
            'due_date' => 'date:Y-m-d',
            'tags' => 'array',
        ];
    }
}
```

`fill()` is also callable directly on any `Form` you build by hand. It walks the built tree eagerly, so call it after the schema is complete; it overrides an existing default, including a closure default, while a closure default on a field the state does not mention still evaluates at serialization.

## List page defaults

The list page serves your `table()` as is, with two defaults. When you never call `recordUrl()`, rows link to each record's **view** page, falling back to the edit page when the resource registers no view page (suppress either with an explicit `->recordUrl(null)`). The auto record URL applies to the Eloquent `query()` path; a table on the array `records()` path sets its own. And when the resource registers a create page, a Create action labelled `New {label}` sits in the [page header](#the-page-header-and-widgets), beside the heading, which is where Filament's generated list page puts it. Override `getHeaderActions()` to replace or remove it; the table's own `toolbarActions()` no longer touch it.

This moved in ADR-0100. Before it, the Create action was appended to the table toolbar, and declaring any toolbar action suppressed it. A resource that restated `New {label}` in its own toolbar to keep the button now shows it twice, so drop the restatement.

A Delete row action is deliberately not automatic. When you want one, it is the existing action machinery against the destroy route:

```php
use Oriel\Oriel\Schema\Components\Action;

Action::make('Delete')
    ->action('/projects/{key}')
    ->method('delete')
    ->color('danger')
    ->requiresConfirmation()
```

## The view page

A resource declares an infolist the same way it declares a form or a table:

```php
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Entries\TextEntry;

Infolist::make()->record(['name' => 'Alpha', 'status' => 'active'])->schema([
    TextEntry::make('name'),
    TextEntry::make('status')->badge()->color('success'),
]);
```

In a resource that is an `infolist(Infolist $infolist): Infolist` method, and the view page renders whatever it returns. The method is **optional**: a resource that never overrides it renders an empty container rather than failing, which is what keeps an index only resource legal.

The view page lives at the bare `/{record}` path and is named `{slug}.view`. It renders the title with an Edit action beside it when the resource registers an edit page, then the infolist.

See [Infolists](17-infolists.md) for the entry vocabulary.

### Row links now prefer view

When a resource registers both a view page and an edit page, list rows link to **view**. This mirrors Filament, whose list page walks the literal order `['view', 'edit']` and takes the first that resolves.

This changed in ADR-0036. Before it, rows linked to edit, because there was no view page to prefer. If you want the old destination, say so explicitly, which has always taken precedence over the default:

```php
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')->recordUrl('/projects/{key}/edit');
```

One narrowing to know about: Filament also consults `canView()` and `canEdit()` when picking the destination. Oriel has no policy layer of its own and reaches authorization through ordinary Laravel middleware and policies, so its precedence is based on which pages the resource registers, not on per record authorization.

## Moving between records

A reader who opened one record from a filtered, sorted list usually wants the record beside it in **that** list, not in the whole table. `RecordNavigation` draws previous, next and the reader's position, and resolves all three from the table's own filtered, ordered set.

It needs three things: the table that defines the set, the key of the record being looked at, and where a neighbour is opened.

```php
use Oriel\Oriel\Schema\Components\RecordNavigation;
use Oriel\Oriel\Schema\Components\Table;

RecordNavigation::make()
    ->table(Table::make('projects')->records([
        ['_key' => '1', 'name' => 'Alpha'],
        ['_key' => '2', 'name' => 'Beta'],
    ]))
    ->record('1')
    ->url('/projects/{key}/edit');
```

In a resource that reads as one line of a record page's `content()`, and the table comes through the same `getTable()` accessor the list page and the bulk routes use:

```php
use App\Resources\ProjectResource;
use Oriel\Oriel\Schema\Components\RecordNavigation;

class EditProject extends EditRecord
{
    protected function content(): array
    {
        return [
            RecordNavigation::make()
                ->table(ProjectResource::getTable())
                ->record((string) $this->project()->getKey())
                ->url(fn (string $key): string => ProjectResource::getUrl('edit', ['record' => $key])),
            ...parent::content(),
        ];
    }
}
```

For the record page to know which set the reader came from, the list has to hand it over. Turn that on with one call on the table, and each row's link carries the table's own logical query string:

```php
use Oriel\Oriel\Schema\Components\Table;

Table::make('projects')->recordUrlCarriesState();
```

Nothing is stored anywhere. The URL is the state, exactly as it already is for the list itself, so a record page link is shareable and cannot expire out from under a reader. The neighbour links carry it forward too, on every step rather than only the first, which the node does for you.

What rides is the sort, the grouping, the search, the per-column searches and the filters: everything that decides which records are in the set and in what order. `page` and `per_page` do not ride, because they describe a window over the set rather than the set, and a neighbour spans every page.

### The set is the reader's, and it is re-derived every time

Neighbours are anchored on the current record's **key** and worked out from where that record sits **now**. That has consequences worth knowing:

- A record inserted or deleted elsewhere in the set moves the position readout and never makes Next skip a record or hand back the one you just left.
- Re-sorting gives you the neighbours of the new order.
- A record that has left the set — filtered out, or deleted, while you were looking at it — draws no neighbours and says so, rather than sending you somewhere from a stale position.

### Both edges are drawn, and disabled

The first record's Previous and the last record's Next render as disabled controls rather than disappearing or wrapping around. The position readout is the reason: "Next" from "340 of 340" landing on "1 of 340" would contradict the number beside it.

### It needs a total order

Two rows that tie have no defined neighbour, and a database is free to return them in either order on either request. Oriel's default already prevents this: `defaultKeySort` appends the model's key behind whatever order resolves, and it is on unless you turn it off. If you do turn it off, name the row key in `defaultSort()` yourself; otherwise `orderedKeys()` refuses rather than returning a coin flip dressed as a position.

### Resolving the set yourself

The two members behind the node are public, so an application can answer the same questions without drawing anything:

```php
$keys = $table->orderedKeys($request);                       // every matching key, in order
$where = $table->recordNeighbours($request, $currentKey);    // previous, next, position, total (or null)
```

They are the ordered members of the same family as `filteredQuery()` and `matchingKeys()`, which omit the sort on purpose because a select-all resolution does not need one. Unlike `matchingKeys()`, neither applies `checkIfRecordIsSelectableUsing()`: navigation resolves a set a reader can **read**, and a record they cannot tick is still one they can open.

A `records()` table works too, and trivially: that source never consults the request, so its set is the whole array in the order you handed it over.

Filament v5 has no equivalent. Its `EditRecord` and `ViewRecord` resolve one record by key and never see the table, so a prev/next there would have nothing to derive a set from. See [ADR-0075](adr/0075-record-to-record-navigation.md).

## The page header and widgets

The four pages draw Filament's header row: the heading, an optional subheading under it, and the header actions beside them, stacked on a narrow screen and in a row from `sm` upward. Around the body sit two widget bands, one after the header and one after the body. Each is a hook under Filament's name, so a subclass changes one position without splicing `content()`:

```php
use App\Models\Project;
use App\Resources\ProjectResource;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Stat;

class ListProjects extends ListRecords
{
    protected ?string $subheading = 'Every project, its owner and its budget.';

    protected function getHeaderWidgets(): array
    {
        $inView = ProjectResource::getTable()->filteredQuery($this->request()) ?? Project::query();

        return [
            Stat::make('Projects in view', fn (): int => (clone $inView)->count()),
            Stat::make('Active in view', fn (): int => (clone $inView)->where('status', 'active')->count()),
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 3;
    }
}
```

| Hook | Default |
| --- | --- |
| `getHeading()`, or `protected ?string $heading` | the page title |
| `getSubheading()`, or `protected ?string $subheading` | none |
| `getHeaderActions()` | Create on the list page, Edit on the view page, none on the create and edit pages |
| `getHeaderWidgets()` and `getHeaderWidgetsColumns()` | none, 2 columns |
| `getFooterWidgets()` and `getFooterWidgetsColumns()` | none, 2 columns |

The widgets are ordinary components in a `Grid`, so a `Stat`, a `Chart` or anything else composes there, and an empty band is not drawn. The view and edit pages answer `getRecord()`, which is how a widget reaches the record. The heading is separate from the browser title: overriding `$heading` changes the `h1` and leaves the `<title>` alone.

A widget over the list table's rows reads the table directly, as above, because the table and the widget are built in the same request. Filament needs a bridge between two components for this (`InteractsWithPageTable`) and Oriel does not. Two cases refuse, both because `filteredQuery()` also serves bulk actions: a table that declares `checkIfRecordIsSelectableUsing()`, since a predicate written in PHP cannot ride a query, and a table with `maxSelectableRecords()` whose matching set is larger than the cap. Count over the table's `query()` yourself on either.

A page that overrides `content()` and splices `parent::content()` still can: the header row is always the first element, followed by the header widget band when there is one. A hidden widget or header action takes no space, and a band or action group with nothing visible in it is not drawn at all.

Three differences from Filament's header are deliberate and measured. The heading fills the row, so a long one squeezes beside the actions rather than pushing them onto a line of their own from `sm`, where Filament's header wraps. The actions sit level with the top of the heading (see [Composing a page header](15-pages.md#composing-a-page-header)). And the widgets are built with the page rather than loaded one by one as Filament's Livewire widgets are, so they rebuild when a table in the body changes state; a slow one belongs in a [region](15-pages.md#regions-reloading-one-part-of-a-page).

The hooks added members to the four pages: `getHeading()`, `getSubheading()`, `$heading`, `$subheading`, `getRecord()` and `resolveRouteRecord()`, the last replacing the private `record()` both record pages carried. A subclass written before them that declares one of these names with a narrower visibility, a `private $heading` for instance, no longer loads; rename it or take Filament's member.

## Labels and titles

Everything textual derives from `$model` and is overridable. `getModelLabel()` is the lowercased headline of the model basename (`Project` becomes `project`), `getPluralModelLabel()` pluralizes it, and the page titles follow: the list page is the title cased plural, create is `Create {label}`, edit is `Edit {label}`. Override with `protected static ?string $modelLabel`, `$pluralModelLabel`, or `$slug`. The submit labels are `Create` and `Save changes`, and a `submitLabel()` call in your `form()` overrides them.

### The record title

A resource can name its records. Declare the attribute that does it, as Filament v5 does:

```php
use Oriel\Oriel\Resources\Resource;

final class ProjectResource extends Resource
{
    protected static ?string $model = Project::class;

    protected static ?string $recordTitleAttribute = 'name';
}
```

`getRecordTitle(?Model $record)` then returns that attribute's value, and falls back to the model label when there is no record, no attribute, or nothing readable in the attribute (a null, or a blank string, which Filament v5 would print as an empty title). `hasRecordTitle()` says whether an attribute is declared. Override `getRecordTitle()` to compose a title from more than one column, and every place below follows.

Three places name a record through it. The edit and view pages read `Edit Renderer audit` and `View Renderer audit` instead of `Edit project`, in the browser title and in the heading. Global search takes the attribute as its default searchable attribute and the title as its default result title, so a resource that declares a record title joins global search without a `getGloballySearchableAttributes()` of its own, and `protected static bool $isGloballySearchable = false` keeps it out. A resource without a record title is unchanged: its pages keep the lowercase model label and it stays out of search until it declares attributes. The create page names no record and is unchanged either way.

Two things v5 uses a record title for are not drawn. Breadcrumbs are navigation chrome Oriel leaves to the application (see [Pages](15-pages.md)). Row action modal headings are yours: Oriel ships no record action with a default heading, so a `modalHeading()` closure that wants the title takes `$record` and calls `ProjectResource::getRecordTitle($record)`.

v5 also title cases the model label when a resource has no record title (`Edit Project`). Oriel keeps the lowercase label its pages have always used, so declaring a record title is the way to a capitalised page title.

## Customizing the pages

`getPages()` names the page class serving each screen. The shipped generic pages (`ListRecords`, `CreateRecord`, `EditRecord` under `Oriel\Oriel\Resources\Pages`) serve any resource; subclass one and repoint `getPages()` when you need a different `getRedirectUrl()` or a reshaped `content()`:

```php
use App\Resources\Pages\CreateProject;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;

class ProjectResource extends Resource
{
    public static function getPages(): array
    {
        return [
            'index' => ListRecords::class,
            'create' => CreateProject::class,
            'edit' => EditRecord::class,
        ];
    }
}
```

## Resources with modal editing

A resource that edits in modals on the list page, instead of navigating to Create and Edit screens, keeps only the index page. This is the Oriel spelling of Filament v5's "simple" resources, where `getPages()` omitting a page is the supported way to drop it:

```php
use Oriel\Oriel\Resources\Pages\ListRecords;

class UserResource extends Resource
{
    public static function getPages(): array
    {
        return ['index' => ListRecords::class];
    }
}
```

`routes()` then registers only `{slug}.index`, requires neither `$storeRequest` nor `$updateRequest` (the guard is scoped to the mutation routes actually bound), and the list page skips both of its defaults, since there is no edit page for rows to link and no create page for a toolbar action to reach. Your `table()` declares its own `recordUrl()`, row actions, and toolbar actions, and their modal forms post to routes you register yourself, ordinary Laravel routes with ordinary handlers, exactly as on a hand wired page. `hasPage('edit')` answers whether a page was declared, `getUrl()` rejects a page the resource suppressed, and `getPages()` must keep `index`, a resource without a list page has nothing to register.

## Sharing the table with bulk routes

`getTable()` returns the configured list table, `table()` applied to a fresh builder, and is the blessed accessor for the shared table pattern: a bulk endpoint re-resolves "select all matching" through the same definition the page rendered, so the two cannot drift (see [Bulk actions](10-tables/05-bulk-actions.md)).

```php
use App\Resources\UserResource;
use Illuminate\Http\Request;

public function deactivateBulk(Request $request)
{
    $query = UserResource::getTable()->filteredQuery($request);

    // subtract the exclude list, act on the resolved set...
}
```

The list page itself builds through `getTable()`, so a bulk route and the rendered page always see one table.

## Authorizing a resource

Oriel has no authorization builder, and that is the intended path rather than a gap waiting to be filled. Everything Filament's per resource authorization does resolves to Laravel's `Gate` and to model policies underneath, so the wiring already exists in your application and a second copy of it inside Oriel would add naming rather than capability. Guard the route group, and let policies decide the rest.

The five write routes a resource binds ask the model's policy before they write, with Filament v5's ability names:

| Route | Policy method | Arguments |
| --- | --- | --- |
| `store` | `create` | the user |
| `update` | `update` | the user and the record |
| `destroy` | `delete` | the user and the record |
| `restore` | `restore` | the user and the record |
| `forceDelete` | `forceDelete` | the user and the record |

The record is resolved first, so a row outside the resource's scope answers 404 whatever the policy says, and a row inside it answers 403 when the policy refuses. A denied request writes nothing and, for `store` and `update`, is refused before the form request validates, a Precognition request included. A model with no policy, or a policy that does not declare the method, allows the request, as Filament does by default, so an application that never wrote a policy keeps working and one that did starts being asked. The check asks Laravel's default guard through `Gate`, and a policy method that needs a signed in user refuses a guest. It does not consult `Gate::before()` on its own when no policy exists, which Filament does.

To answer differently, or to opt a resource out, override `authorizeMutation()`:

```php
use Illuminate\Database\Eloquent\Model;

public static function authorizeMutation(string $ability, ?Model $record = null): void
{
    // an empty body opts the resource out of the check
}
```

Reading routes, the reactive re-evaluation routes and your own action routes are not asked, as in Filament: a table's inline editable columns, a row action posting to your controller and a reorder all stay yours to authorize. The export and import routes answer only for a visible, enabled action of that key.

Guard the route group the way you always did:

```php
use App\Models\User;
use App\Resources\UserResource;

Route::middleware(['auth', 'can:viewAny,'.User::class])->group(function (): void {
    UserResource::routes();
});
```

Inside a page or a handler, authorize as you would anywhere in Laravel, with `$this->authorize()`, a policy check in a FormRequest, or a `can` middleware on the individual route. A non navigating write is the one place Oriel asks you to be explicit rather than letting you forget: a form declaring `saveUsing()` must also declare `authorizeSaveUsing()` or `saveWithoutAuthorization()` or it refuses to serialize, and the closure must answer a literal `true` to permit the write. See [Saving without navigating](05-forms/23-saving-without-navigating.md).

Filament's one concept with no Oriel equivalent is `canAccessPanel()`, which gates entry to a panel as a whole. Oriel has no panel, so there is nothing for it to gate, and route middleware covers the same ground. The one coarse gate Oriel does own is global search, where `canGloballySearch()` is the per resource override that fails closed, and it is worth setting deliberately because the search endpoint reaches across every registered resource at once. See [Global search](19-global-search.md).

## Scoping a resource to a tenant

Oriel has no tenancy feature, and multi tenancy needs one less than it looks. Filament's `tenant()` resolves to three ordinary Laravel pieces: a route prefix, a global scope on the model, and a middleware that reads the tenant from the route and resolves it by hand. You already have all three.

Scope the model, which is the part that actually keeps one tenant's rows away from another:

```php
use Illuminate\Database\Eloquent\Builder;

protected static function booted(): void
{
    static::addGlobalScope('tenant', function (Builder $query): void {
        $query->where('team_id', request()->attributes->get('tenant')?->getKey());
    });
}
```

Then prefix the routes and resolve the tenant in middleware, exactly as you would for any other route parameter. Because the scope lives on the model, every Oriel surface inherits it without knowing tenancy exists: a table's `filteredQuery()`, a bulk route's `matchingKeys()`, a relation manager's parent query, and a resource's global search results are all ordinary model queries, so all four are scoped by the same one line.

The single piece that genuinely has no home in Oriel today is Filament's tenant switcher menu, which is shell chrome. That belongs with the navigation and user menu surfaces Oriel does not draw, and your own layout is where it goes.

## Nested resources

A resource can live under another: its pages sit under the parent record's URL, and every read and write is scoped to that record. Declare the parent on the child, as Filament's `$parentResource`:

```php
class ProjectTaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $parentResource = ProjectResource::class;

    protected static ?string $parentRelationship = 'tasks';

    protected static ?string $inverseRelationship = 'project';
}
```

`$parentRelationship` is the relationship on the parent model that holds the children (default: the plural camel case of the child model's basename), and `$inverseRelationship` is the `BelongsTo` or `MorphTo` on the child that points back (default: the camel case of the parent model's basename). The route parameter is the inverse relationship's name, singular, snake case, so here `{project}`; `{record}` stays the child's own key. The child registers its own routes, since there is no panel to register them from, and the default prefix is the parent's prefix, `{project}` and the child's slug:

```php
Route::middleware(['auth'])->group(function () {
    ProjectTaskResource::routes('projects/{project}/tasks');
});
```

Pass the prefix whenever the parent was registered under a path that is not its slug, as above; it must contain the parameter. A prefix that does not, an inverse that is not a `BelongsTo` or `MorphTo`, a parent relationship the parent model does not define, and an inverse named like a reserved parameter are each refused at registration.

**The parent boundary comes first.** Every page and route of a nested resource resolves the parent through the parent resource's own record binding before it reads anything of the child: a parent that does not exist, or that its resource scopes out, answers 404. Then the reader needs `view` or `update` on the parent record, as Filament's nested pages ask `canView() || canEdit()`, or the request answers 403. Override `authorizeAsParent(Model $parent)` on the parent resource to answer differently. Only then is the child resolved, through the same scope the list draws plus the parent, so a child under the wrong parent is a 404 on every route, indistinguishable from one that does not exist. A write asks the parent's `update` before the child's own ability, through the parent resource's `authorizeMutation()`, the owner first rule a [relation manager](18-relation-managers.md) follows.

The list, the record lookup, record navigation, bulk selection, saved views and an export all read the table's query, so one scope covers them. Create goes through the parent's relationship, so the foreign key is the parent's, and an update drops the inverse relation's keys, so a record cannot be moved to another parent through its own page. A nested resource's table must be fed by `query()`, since a `records()` table has no query to scope. The parent is authorized when it first resolves, so a route you build yourself from `getTable()` under the nested prefix (a bulk action, a row action's endpoint) is behind the same 404 and 403 as the pages. A write handler asks the parent's `update` outside `authorizeMutation()`, so a child that overrides that hook for its own ability cannot drop the ask, and a resolved record is checked against the parent again, so an overridden `resolveRecord()` that drops the scope still cannot open another parent's child.

A table beside the record on a page is composition rather than a framework member: `ProjectTaskResource::getParentRecord()` reads the parent in any closure and `Table::filteredQuery()` serves the query, so build the table with the parent record in hand. A [relation manager](18-relation-managers.md#on-a-nested-resources-child) placed on a nested child follows the same chain.

A nested resource has no import routes: an importer resolves and writes rows with no parent to scope it, so it could update a child of another parent, and an `ImportAction` on one fails when its table serializes. Export is a read and stays. A form relationship field or relation container on the inverse relation (`Select::make('project')->relationship('project')`) saves through `associate()` and would move a record, so a nested resource refuses it when the form is built, naming the field and the inverse, whatever the name's case and for any other relationship on the same foreign key: leave the parent out of a nested form, because the route names it. An overridden `handleRecordUpdate()` must keep dropping the inverse keys, as the default does.

```php
$index = ProjectTaskResource::getUrl('index', ['project' => $project]);
$edit = ProjectTaskResource::getUrl('edit', ['project' => $project, 'record' => $task]);

return redirect($edit);
```

A URL takes the parent parameter from its arguments, else from the request it is built in, as Filament guesses a missing one. `getTable()` and `routeUrl()` take the parent as an argument too, for code that runs outside a nested route: `ProjectTaskResource::getTable($project)`. Without a parent in either place they throw rather than read unscoped. `getParentRecord()` is the accessor `table()` and `form()` read the parent record through.

The pages name the parent under the heading (the parent resource's record title), since Oriel draws no breadcrumb. A nested resource is left out of global search, as Filament emits no result URL for one either. Breadcrumbs, sub navigation and navigation items are panel chrome and stay refused, as does the `make:filament-resource --nested` scaffold.

Nesting goes to any depth. A resource nested under a nested resource takes one route parameter per level (`/projects/{project}/tasks/{task}/subtasks`), every ancestor is resolved through its own scoped binding and must allow `view` or `update`, so a wrong grandparent or parent is a 404 and a refused one a 403 before the child is read (even when a middle resource overrides its record lookup and drops its scope), and the writes ask the direct parent's `update` as at one level. A chain that repeats a route parameter name or loops back on itself throws when it registers. A URL fills the ancestor parameters from the parent record's own inverse relationships, so passing the direct parent is enough.

Not built yet: `$relatedResource` on a relation manager so its rows link to these pages, relation managers on a nested child, and Filament's whole-page `ManageRelatedRecords`.

## What a resource is not yet

A resource is List, Create, View, and Edit, and deliberately nothing more today. Not included, each awaiting its own design pass: panels and navigation, global search, soft delete resolution beyond a `resolveRecord()` override, page level header hooks (decided at [ADR-0100](adr/0100-the-page-header-doctrine-sitting.md) and not yet built: the four resource pages will gain Filament's `getHeaderActions()`, `getHeaderWidgets()` and `getFooterWidgets()`, and until then the view page's Edit action rides its content), and authorization sugar (see [Authorizing a resource](#authorizing-a-resource) above, which is the intended path rather than a deferral, matching how Filament v5 leans on model policies rather than a per resource authorize builder). Record titles in the edit heading (Filament's record title attribute) are also deferred; the edit title uses the model label.

Design rationale: [ADR-0029 Resources](adr/0029-resources.md), and [ADR-0036 View pages and infolists](adr/0036-view-pages-and-infolists.md) for the view page and the row link precedence.

Relation managers, which put a record's children on its own page, are their own class beside a resource rather than resource surface: see [Relation managers](18-relation-managers.md).

Related pages: [Pages](15-pages.md), [Relation managers](18-relation-managers.md), [Infolists](17-infolists.md), [Forms](05-forms/01-getting-started.md), [Tables getting started](10-tables/01-getting-started.md).
