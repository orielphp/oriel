# Relation managers

A relation manager shows one record's children as a table, on the parent's own page, with its own create, edit and delete. A project's tasks, an order's line items, a post's comments.

It is a class that composes two things you already have: a [Table](10-tables/01-getting-started.md) scoped to the relation, and the [modal actions](14-modals-and-effects.md) that mutate it. What it adds on top is the part that is easy to get wrong on your own, and it is a security boundary: every child is reached through its parent, so a child id belonging to somebody else's parent is a 404 rather than a leak.

Design rationale: [ADR-0037 Relation managers and table query string identity](adr/0037-relation-managers.md).

## A relation manager

Declare the parent's relationship method, the child table, and (if you want create and edit) the child form.

```php
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $storeRequest = StoreTaskRequest::class;

    protected static ?string $updateRequest = UpdateTaskRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable()->sortable(),
            TextColumn::make('due_date')->label('Due')->date()->sortable(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->label('Title')->required(),
        ]);
    }
}
```

`$relationship` names a method on the parent model. `table()` receives a Table that is already scoped to that relation and already carries its query string identity (see below), so you declare columns and filters and nothing else. `form()` is optional, exactly as Filament's is: a manager whose rows are never edited returns the builder untouched.

Validation is owned by your own FormRequest classes, the same convention [resources](16-resources.md) use. Both are required, and registration fails immediately if either is missing rather than waiting for the first submit. The store route validates under the `create` operation and the update route under `edit`, and a modal posting to either is drawn under the same one, so a `visibleOn(Operation::Create)` field shows in the create modal and is required only there. A live field's Precognition request to either route, or to attach, is answered without writing, as on a resource.

## The owner record

`table()` and `form()` are instance methods, and the instance Oriel builds for them knows the record the manager hangs from. Read it with `$this->getOwnerRecord()`, as a Filament relation manager does:

```php
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title'),
        ])->heading($this->getOwnerRecord()->name.' tasks');
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('title')->helperText('A task of '.$this->getOwnerRecord()->name),
        ]);
    }
}
```

Every path that builds the manager sets the owner: `getTable($parent)` for a page render and for the export, import, bulk and options routes, and the form behind the store, update, prefill and options routes. A modal you build against a manager route gets it too, resolved only if `form()` asks. An instance you build with `new` has none, and `getOwnerRecord()` throws a `LogicException` saying so.

The static hooks (`mutateFormDataBeforeCreate()`, `mutateFormDataBeforeSave()` and `handleRecordUpdate()`) have no instance, and their signatures are unchanged so existing overrides keep working. Read the owner inside them with `static::writeOwner()`, which the store and update routes set around the write and clear when it ends, even when a hook throws:

```php
public static function mutateFormDataBeforeCreate(array $data): array
{
    $data['team_id'] = static::writeOwner()->team_id;

    return $data;
}
```

Called anywhere else, `writeOwner()` throws a `LogicException` saying it is only readable while a request is writing. `handleRecordCreation($parent, $data)` still receives the owner as an argument.

## Registering the routes

Call `routes()` from your routes file, passing the parent resource.

```php
// routes/web.php
use App\Resources\ProjectResource;
use App\Resources\RelationManagers\TasksRelationManager;
use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(function () {
    ProjectResource::routes('oriel-projects');
    TasksRelationManager::routes(ProjectResource::class, 'oriel-projects');
});
```

The second argument is the path prefix, and it defaults to the resource's slug. Pass it when your resource is pathed somewhere other than its slug, as above, so the child routes sit under the parent's real path. Route names always key on the slug, so they do not move when the prefix does.

These register, beside the export and import routes described on the [exports](23-exports.md) and [imports](24-imports.md) pages:

| Method | Path | Name |
| --- | --- | --- |
| POST | `oriel-projects/{record}/tasks` | `projects.tasks.store` |
| POST | `oriel-projects/{record}/tasks/bulk-destroy` | `projects.tasks.bulkDestroy` |
| GET | `oriel-projects/{record}/tasks/options/{field}` | `projects.tasks.options` |
| GET | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.show` |
| PUT | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.update` |
| DELETE | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.destroy` |

`record` is the parent and `child` is the child. Both names are reserved on these routes, alongside the `record` and `resource` a resource route already reserves. The GET on a child exists so an edit modal's `prefill()` has something to read.

Every mutation route is bound whether or not an action points at it, since a manager's actions live on a table your page draws, except the four soft-delete routes (`restore`, `forceDelete`, `bulkRestore`, `bulkForceDelete`), which bind only when the related model uses `SoftDeletes`. `routes(ProjectResource::class, except: [...])` leaves unbound the ones you draw no action for: `destroy`, `bulkDestroy`, and the attach family (`attach`, `detach`, `bulkDetach`, `attachable`) or the associate family (`associate`, `dissociate`, `bulkDissociate`, `associatable`). A name for the other family is ignored and an unknown one is refused at registration.

The write routes ask the related model's policy before they write, with Filament v5's ability names:

| Route | Policy method | Arguments |
| --- | --- | --- |
| `store` | `create` | the user |
| `update` | `update` | the user and the child |
| `destroy` | `delete` | the user and the child |
| `bulkDestroy` | `deleteAny` | the user |
| `attach` | `attach` | the user |
| `detach` | `detach` | the user and the child |
| `bulkDetach` | `detachAny` | the user |
| `associate` | `associate` | the user |
| `dissociate` | `dissociate` | the user and the child |
| `bulkDissociate` | `dissociateAny` | the user |

The parent and the child are resolved through the parent first, so a row outside the relation never reaches the policy: `update` and `destroy` answer 404 for it, and `detach` and `dissociate` keep answering as they did, a redirect that changes nothing. A model with no policy, or a policy without the method, allows the request, as Filament does by default. The bulk routes ask the `Any` method once, as Filament does unless a bulk action opts into per record checks, so a policy that must refuse a single record in a bulk delete is enforced by scoping the manager's table, not by `delete()`. Override `authorizeMutation(Model $parent, string $ability, ?Model $record = null)` on a manager to answer differently, or with an empty body to opt it out. On a `BelongsToMany`, bulk delete deletes the related model itself, as v5 does, so pivot rows other owners hold for it are left dangling unless the database cascades them.

The reads ask the related model's policy too, and a refusal answers 404 as a row outside the scope does, so a refusal confirms nothing:

| Route | Policy method | Arguments |
| --- | --- | --- |
| the options route, the attach and associate pickers, an export submit, an import example | `viewAny` | the user |
| the prefill read of one child | `viewAny`, then `view` | the user, then the user and the child |

The write routes never ask `viewAny`: a write asks its own ability. A reader's own ownership of the parent is not asked on a read either, because the parent resolves through the resource's scoped query and the page that hosts the manager is the author's to gate. `canViewAny($parent)` and `canView($parent, $record)` give you the same two answers to hide a region or a row action on, and `authorizeView(Model $parent, string $ability, ?Model $record = null)` is the hook to override, with an empty body to opt a manager out.

The options route serves the async selects of the manager's own `form()`, as the resource options route serves a resource's. A select there that is searchable over a relationship, or searches with `getSearchResultsUsing()`, is pointed at it automatically, including in create and edit modals you add to the table outside `table()`. The parent resolves through the resource and an edit form's `?row=` through the parent, so another parent's child is a 404, and a search closure's `$record` is that child. A row action declared in `table()` keeps its own gate: the row resolves through the table's query, and a row the action is hidden for is a 404, as its modal would refuse to open.

## On a nested resource's child

A manager can sit on the Edit or View page of a [nested resource](16-resources.md#nested-resources)'s child. Register it with the child resource, as for any owner, with `OrderLinesManager::routes(ProjectTaskResource::class)`. The routes default to the owner's own prefix, so they carry one parameter per ancestor, `projects/{project}/tasks/{record}/order-lines`, and an explicit prefix must carry every ancestor's parameter or registration throws. The owner resolves under its parent chain first, so a task under another project is a 404 on every manager route. A read asks `view` or `update` on every ancestor. A write asks the same, then `update` on the parent, then on the owner, then the related model's ability. Every URL the manager draws fills the ancestor parameters from the owner's own relationships. Registration also refuses a manager whose store route another owner already answers, since Laravel would let the first registered shadow the second.

## The parent scoping is the point

Every handler resolves the parent first and the child through it:

```php
class RelationManager
{
    // What resolveRecord does, and the reason this is a class rather than a
    // documented snippet you copy.
    public static function resolveRecord($parent, $key)
    {
        return $parent->tasks()->findOrFail($key);
    }
}
```

A task id belonging to a different project raises `ModelNotFoundException` and Laravel renders a 404. That is the same response a task id which does not exist at all produces, deliberately: distinguishing them would confirm that somebody else's record exists.

Creation goes through the relation too, so the foreign key is set by Eloquent. A `project_id` in the submitted payload is ignored rather than honoured, and it does not belong in your FormRequest rules.

If you write this pattern by hand instead, this is the part to get right. A `Task::findOrFail($key)` scoped to nothing looks identical on your own data and hands out everybody else's.

## Placing it

There is no automatic placement. `getTable()` returns an ordinary table node, so you put it wherever it belongs, using the containers you already have.

```php
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Schema\Components\Section;

class EditProject extends EditRecord
{
    protected function content(): array
    {
        return [
            ...parent::content(),
            Section::make('Tasks')
                ->description('This project\'s work')
                ->schema([
                    TasksRelationManager::getTable($this->project()),
                ]),
        ];
    }
}
```

That works inside a [Section](04-components/02-section.md), a [Tab](04-components/08-tabs.md), a [Grid](04-components/06-grid.md) column, or straight into a page's content. To put one below a resource's edit form, subclass the shipped Edit page and append to `content()`, then point `getPages()` at your subclass.

Filament auto-places relation managers below the form and only lets you move them by overriding the page's `content()` wholesale. Oriel skips the auto-placement and keeps the override, which is strictly more flexible; the cost is that a manager you declare but never place renders nothing.

## Actions

Point the actions at this parent's routes with `getUrl()`:

```php
use Oriel\Oriel\Schema\Components\Action;

class TasksRelationManager extends RelationManager
{
    public static function deleteAction($project): Action
    {
        return Action::make('Delete')
            ->action(static::getUrl(ProjectResource::class, 'destroy', $project))
            ->method('delete')
            ->color('danger')
            ->requiresConfirmation();
    }
}
```

`getUrl()` binds the parent and leaves the child as the `{key}` placeholder that a row action substitutes per row. An [export action](23-exports.md) posts to `getUrl($resource, 'export', $parent)`, or with the bulk action's key as a fourth argument, and exports this parent's rows. An [import action](24-imports.md) posts to `getUrl($resource, 'import', $parent)`, with its upload and example routes beneath. Everything else is the ordinary [action](06-actions.md) and [bulk action](10-tables/05-bulk-actions.md) machinery: a create or edit action carries a `schema()` and opens a modal, a delete carries `requiresConfirmation()`, and a bulk delete posts the usual selection envelope, resolved against this relation.

The attach, detach, associate and dissociate actions are built for you rather than by hand, because each one needs a route and a picker the manager already knows about. See [attaching and detaching](#attaching-and-detaching) below.

## Read-only on a view page

A read-only relation manager is the same table with no actions declared. There is no separate mode to turn on:

```php
class ViewProject extends ViewRecord
{
    protected function content(): array
    {
        return [
            ...parent::content(),
            // No actions declared, so there is nothing to mutate with.
            Section::make('Tasks')->schema([
                TasksRelationManager::getTable($this->project()),
            ]),
        ];
    }
}
```

It still sorts, searches, filters and pages, because reading is exactly what read-only leaves alone. Filament reaches the same place from the other direction, by denying every mutating action's authorization on a view page.

Two switches make it explicit. On a view page, `$this->relationTable(TasksRelationManager::class)` draws the manager's table read only (`ViewRecord::relationTable()`, which calls `getTable($record, readOnly: true)`): the reorder toggle goes, and you declare no write action beside it. The write routes stay open for the edit page, because they cannot tell which page asked.

To lock a manager everywhere, declare `protected static bool $readOnly = true` or override `isReadOnly()`. Every write route (store, update, destroy, bulk destroy, restore, force delete and their bulk forms, attach, detach, bulk detach, associate, dissociate, bulk dissociate, and the import submit and upload) then answers 403 after the parent resolves and before the owner's `update` policy is asked, nothing is written, the action factories (`attachAction()`, `detachAction()`, `associateAction()`, `dissociateAction()`, their bulk forms and the four soft delete ones) return hidden actions, and the table draws no reorder. Reads stay open, and so does the export submit, which writes only its own bookkeeping. An action you build by hand is refused on click, not hidden. Filament turns this on by default for a manager on a view page; here the page decides, as above.

## Titles and labels

Declare `protected static ?string $title`, `$modelLabel` and `$pluralModelLabel` as you would on a Filament manager, and one seam serves every reader of them: `getTitle()`, `getModelLabel()` and `getPluralModelLabel()`. The title is always the table's heading, and with none declared it is the relationship name as a headline (`workItems` heads the table "Work Items"), as in Filament; a `heading()` you set in `table()` wins, since `table()` runs after, and `heading(null)` there draws none. A declared plural label names the empty state ("No work items") and the bulk notifications ("Deleted 2 work items", singular for one), and the model label words the attach and associate actions ("Attach work item"). Declare no labels and the notifications keep counting "records". The model label defaults to the record label, and the plural to its plural. These are static and take no owner or page argument, where Filament's `getTitle()` takes both.

## Two tables on one page

A page with a relation manager has at least two things that want URL state: the parent screen and the nested table. Without help they would both write `?sort=` and `?page=` and fight.

A table can therefore take a query string identity, which nests every parameter it reads and writes:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;

Table::make('tasks')
    ->queryStringIdentifier('tasks')
    ->columns([TextColumn::make('title')->sortable()]);
```

```
/oriel-projects/1/edit?tasks[sort]=-due_at&tasks[page]=2&tasks[filter][done]=1
```

A relation manager does this for you, using the relationship name, so you never call it there. You call it yourself when you put two ordinary tables on one page.

Three things follow from it, and they are worth knowing:

- **It is opt-in, and that is deliberate.** A table that never calls `queryStringIdentifier()` keeps the plain `sort`, `page`, `per_page`, `search` and `filter[...]` keys it has always used. Nothing you have already shipped changes, and no existing link breaks.
- **A namespaced table reads only its own namespace.** A bare `?sort=` on the URL does not reach it, which is the whole point.
- **Stored column preferences follow the table, not the page.** Two tables on one page keep separate column visibility and order.
- **Forgetting it on the second table is an error, not a mystery.** Serializing a page with two identity-less tables throws, naming both, because they would otherwise share every state key and paging one would page the other. The check runs when the envelope serializes, so it covers a `Page` and any host that builds an `Envelope`. It cannot see two tables split across two separate envelopes on one response, or a table you serialize by hand with `toNode()`.

Filament namespaces only its pagination key this way, because its sort, search and filter state never reaches the URL at all; it lives in the Livewire component and at most persists to the session. Oriel puts all of it in the URL, so a filtered, sorted relation table is a link you can send somebody.

## Unsaved form state is safe

A relation table sits on a page that usually also has a form. Paging, sorting, searching or filtering the table is a real visit that re-fetches the page, and it does **not** discard what has been typed into the form. That is a contract, covered by a browser test that types into a form, pages the table, and checks the typed value is still there.

## Attaching and detaching

A `BelongsToMany` or `MorphToMany` relation manages a pivot row rather than a foreign key, so it gets a different pair of verbs. Declare the attribute that labels a record in the picker, the FormRequest that validates the pivot fields, and build the actions from the manager:

```php
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Fields\Select;

class CollaboratorsRelationManager extends RelationManager
{
    protected static string $relationship = 'collaborators';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $attachRequest = AttachCollaboratorRequest::class;

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name'),
            TextColumn::make('pivot.role')->label('Role')->badge(),
        ]);
    }

    public static function editableTable($project): Table
    {
        return static::getTable($project)
            ->headerActions([
                static::attachAction(ProjectResource::class, $project, [
                    Select::make('role')->label('Role')->options(['editor' => 'Editor', 'viewer' => 'Viewer']),
                ]),
            ])
            ->recordActions([static::detachAction(ProjectResource::class, $project)])
            ->toolbarActions([static::detachBulkAction(ProjectResource::class, $project)]);
    }
}
```

`attachAction()` and `associateAction()` draw Filament's second footer button, "Attach & attach another", by default, as Filament does; pass `another: false` to hide it. It submits the same picker to the same route with `another` in its sealed arguments, keeps the modal open and resets it, through the [second submit](14-modals-and-effects.md) every modal can have.

Four things are worth knowing about that.

**The picker is an ordinary async select.** `attachAction()` builds a modal whose first field is a `recordId` select pointed at a parent-scoped options route, using the same `optionsUrl` contract any [searchable select](05-forms/04-select.md) uses. Already-attached records are excluded from it. Override `modifyPickerQuery()` on the manager to narrow the selectable set further, and `getPickerOptionsLimit()` to change the 50-record cap. The search folds case by Filament's rule, forced on PostgreSQL where `LIKE` is case sensitive and off elsewhere; set `protected static ?bool $forceSearchCaseInsensitive` to choose either way. It is the one rule a `MorphToSelect` type and a select column's relationship search share.

`modifyPickerQuery()` narrows what may be attached, not only what the picker shows. A key that the scope excludes is dropped on submit exactly as an unknown key is, so the picker is a boundary rather than a suggestion. Detaching is deliberately not scoped: a record attached before you added the scope, or before you changed it, stays removable.

**The picker searches one column, or several.** By default it searches `$recordTitleAttribute`, the attribute that also labels each option. Declare `$recordSelectSearchColumns` to search more than one, and a record matches when any of them does:

```php
class CollaboratorsRelationManager extends RelationManager
{
    protected static string $relationship = 'collaborators';

    protected static ?string $recordTitleAttribute = 'name';

    /** @var list<string>|null */
    protected static ?array $recordSelectSearchColumns = ['name', 'email'];
}
```

The columns never reach the browser and are unrelated to what an option shows: the picker above still lists people by name, and a reader who types part of an email finds the person anyway. A column may be a dot path, resolved the same way a [select field's](05-forms/04-select.md) search columns are, so a leading segment naming a relation searches through it. A search term is escaped before it reaches `LIKE`, so searching for `%` matches records containing one rather than every record.

**The picker's options can ride the modal instead.** Set `$preloadRecordSelect` to embed them at serialization, which suits a small fixed catalogue: opening the picker then costs no request at all, and the search endpoint stays available for typing.

```php
class ProjectLabelsRelationManager extends RelationManager
{
    protected static string $relationship = 'labels';

    protected static ?string $recordTitleAttribute = 'name';

    protected static bool $preloadRecordSelect = true;
}
```

The embedded list is the same one the options route serves, so the already-attached exclusion and any `modifyPickerQuery()` scope apply to it unchanged, and it is capped at `getPickerOptionsLimit()`. That cap costs nothing but a scroll, because the picker's accepted set is re-derived from the scope on submit rather than read off the embedded list.

**Pivot fields are flat, and named for their columns.** A field called `role` writes the pivot's `role` column, because the write keeps only the keys that match the relationship's declared `withPivot()` columns. Passing pivot fields without an `$attachRequest` is refused when the action is built, so validated pivot data can never silently vanish.

**A pivot attribute reads as `pivot.<column>` in a table column,** and it is editable through the ordinary edit action: the prefill merges the pivot's attributes flat beside the record's own, and the save splits them back apart, writing the pivot row and the related record separately.

**A create form can carry pivot fields too.** On a `BelongsToMany` or `MorphToMany` manager, the create modal's fields that match the relationship's declared `withPivot()` columns are split off and written to the new child's pivot row, in one transaction with the child, as the edit action splits them on save. The split reads the data after `mutateFormDataBeforeCreate()`, and the pivot write is `handlePivotCreation($relation, $child, $pivotData)`, a static you can override. A manager whose relationship declares no pivot column creates exactly as before. Without the split a pivot field name would reach the related model as an attribute: a SQL error on a model with no mass assignment guard, and a silently lost value on one with `$fillable`.

**Attach and detach are refused on the wrong relationship type,** when you build the action rather than when somebody clicks it. `attachAction()` on a `HasMany` names `associateAction()` in the error, and `associateAction()` on a pivot relation names `attachAction()`.

## Associating and dissociating

A `HasMany` or `MorphMany` child already exists somewhere and just needs its foreign key pointed here. That is `associateAction()`, `dissociateAction()` and `dissociateBulkAction()`, built exactly like the attach family and riding the same picker contract. Dissociating nulls the foreign key rather than deleting the record.

**Associate trusts the picker query, so scope it.** Associate accepts any related row the picker query can see (scoped only by global scopes) and moves it from its current owner without asking that owner's `update` or the child's own policy. A multi tenant app must override `modifyPickerQuery()` to scope it to the rows this user may take, as v5 expects. The same override guards the options and the keys the route accepts.

```php
class TasksRelationManager extends RelationManager
{
    public static function editableTable($project): Table
    {
        return static::getTable($project)
            ->headerActions([static::associateAction(ProjectResource::class, $project)])
            ->recordActions([static::dissociateAction(ProjectResource::class, $project)]);
    }
}
```

## The same record twice

Filament calls this `allowDuplicates()`, and it changes more than it looks like it does: once the same related record can appear twice, the related model's key stops identifying a row. Declare it on the manager:

```php
class TagsRelationManager extends RelationManager
{
    protected static string $relationship = 'tags';

    protected static bool $allowsDuplicates = true;
}
```

A row is then the **pivot row**, keyed by the pivot table's own key, which is what keeps selection and detach unambiguous. Three consequences follow, and all three are deliberate:

- The pivot table needs a primary key of its own. Add `id()` to its migration.
- A row action's `{key}` is a pivot key, so detach removes exactly the row that was clicked and leaves the other copy alone.
- Bulk **delete** is refused on such a manager, because its keys are pivot keys and deleting related records by them would delete the wrong records. Use bulk detach.

Filament switches the pivot column naming in this mode (bare `role` rather than `pivot.role`) because it stops aliasing the pivot columns. Oriel keeps one convention in both modes.

## Restoring and force deleting

A manager whose related model soft deletes can restore and permanently delete its children, one at a time or in bulk. There are four routes, bound by `routes()` beside the others when the related model uses `SoftDeletes`:

| Method | Path | Route name | Policy ability |
| --- | --- | --- | --- |
| PUT | `{slug}/{record}/{relationship}/{child}/restore` | `.restore` | `restore`, with the child |
| DELETE | `{slug}/{record}/{relationship}/{child}/force` | `.forceDelete` | `forceDelete`, with the child |
| PUT | `{slug}/{record}/{relationship}/bulk-restore` | `.bulkRestore` | `restoreAny`, with the related class |
| DELETE | `{slug}/{record}/{relationship}/bulk-force-delete` | `.bulkForceDelete` | `forceDeleteAny`, with the related class |

Like every write here, the owner's `update` is asked first, and a child resolves through the owner's relation, so another owner's trashed child is a 404 and cannot be restored or deleted through this route. A trashed child is reachable only once the manager opts into resolving them, with the same override a resource uses:

```php
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Filters\TrashedFilter;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    public function table(Table $table): Table
    {
        return $table
            ->columns([TextColumn::make('title')])
            ->filters([TrashedFilter::make()]);
    }

    protected static function recordRouteBindingWithoutScopes(): array
    {
        return [SoftDeletingScope::class];
    }
}
```

The four actions are built by the manager, since it knows the URLs: `restoreAction($resource, $parent)`, `forceDeleteAction($resource, $parent)`, `restoreBulkAction($resource, $parent)` and `forceDeleteBulkAction($resource, $parent)`. They are the [soft-delete presets](10-tables/13-soft-deletes.md) pointed at this parent's routes, so a restore shows only on a trashed row.

The bulk routes resolve the selection against the manager's own table, so the trashed filter's state has to reach them for a trashed row to be selectable, which the client does by carrying the table's query string onto the action. Without a `TrashedFilter` in `table()` a trashed row is never on screen, and a bulk restore finds nothing. A selection that could only be partly processed (a live row among them) says so, through [BulkProcessingReport](10-tables/13-soft-deletes.md#reporting-what-a-bulk-operation-actually-did). As with bulk delete, a policy that refuses `restore` for one child while allowing `restoreAny` does not stop that child in a bulk restore, and a bulk write on a manager that allows duplicates is refused, since its row keys are pivot keys.

On a manager whose related model does not use `SoftDeletes` the four routes are not bound at all (they answer 404, and `getUrl()` for them throws a `LogicException` naming the manager), so a policy that denies `delete` but declares no `forceDelete` method cannot be walked around. Only a trashed child is restored or permanently deleted: a live child answers 404, as a key that does not resolve does, and in a bulk write it counts as a failure and is left alone. `routes(except: ['restore', 'forceDelete', 'bulkRestore', 'bulkForceDelete'])` leaves any of them unbound. Replicate is not here: no manager route copies a child.

## Supported relationships

A relation manager manages `HasMany`, `MorphMany`, `BelongsToMany` and `MorphToMany`.

Every other relationship type is refused when the manager resolves it, naming what it got and what is supported. `HasManyThrough` and `HasOneThrough` cannot be created through, so accepting one would mean a second kind of relation manager that legitimately has no create action. `BelongsTo`, `HasOne` and `MorphOne` are not relation-manager shaped in the first place; use a [Select](05-forms/04-select.md) with `relationship()`.

Filament accepts any relationship name and lets an unsupported one fail deep inside an action when somebody clicks it. Refusing early with a message naming the supported set is a deliberate divergence.

## What is not here yet

A manager's rows linking to a [nested resource](16-resources.md#nested-resources)'s pages through `$relatedResource`; a whole page for one relation (Filament's `ManageRelatedRecords`); a replicate route; tabs with badges; and the modal table picker in the attach form. A manager inside another manager is not a Filament member, since Filament hosts managers on the Edit, View and relation pages only. Reordering child records and `preloadRecordSelect()` both ship: see the [reorder](10-tables/10-record-reordering.md) guide and `$preloadRecordSelect` above.

## A relation manager is the canonical region

A relation manager already carries a query string identity, which is exactly what a [region](15-pages.md#regions-reloading-one-part-of-a-page) is named after, so making one reload independently is a two-line change on the page that hosts it. Paging or filtering the child table then refetches that table alone, and the parent form above it keeps unsaved edits without being rebuilt on the server.

```php
protected function content(): array
{
    return [
        ...parent::content(),
        Section::make('Tasks')->schema([
            Region::make(TasksRelationManager::getQueryStringIdentifier()),
        ]),
    ];
}

protected function regions(): array
{
    return [
        TasksRelationManager::getQueryStringIdentifier() => fn (): array => [
            TasksRelationManager::editableTable($this->project()),
        ],
    ];
}
```

Naming the region through `getQueryStringIdentifier()` rather than the literal `'tasks'` is worth the extra characters: the region name and the table's state namespace must match, and deriving both from one method means they cannot drift.

Related pages: [Resources](16-resources.md), [Pages](15-pages.md), [Tables getting started](10-tables/01-getting-started.md), [Bulk actions](10-tables/05-bulk-actions.md), [Modals and effects](14-modals-and-effects.md).
