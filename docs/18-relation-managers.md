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

Validation is owned by your own FormRequest classes, the same convention [resources](16-resources.md) use. Both are required, and registration fails immediately if either is missing rather than waiting for the first submit.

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

Five routes register:

| Method | Path | Name |
| --- | --- | --- |
| POST | `oriel-projects/{record}/tasks` | `projects.tasks.store` |
| POST | `oriel-projects/{record}/tasks/bulk-destroy` | `projects.tasks.bulkDestroy` |
| GET | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.show` |
| PUT | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.update` |
| DELETE | `oriel-projects/{record}/tasks/{child}` | `projects.tasks.destroy` |

`record` is the parent and `child` is the child. Both names are reserved on these routes, alongside the `record` and `resource` a resource route already reserves. The GET exists so an edit modal's `prefill()` has something to read.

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

`getUrl()` binds the parent and leaves the child as the `{key}` placeholder that a row action substitutes per row. Everything else is the ordinary [action](06-actions.md) and [bulk action](10-tables/05-bulk-actions.md) machinery: a create or edit action carries a `schema()` and opens a modal, a delete carries `requiresConfirmation()`, and a bulk delete posts the usual selection envelope, resolved against this relation.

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

## Supported relationships

Version 1 manages `HasMany` and `MorphMany`.

Every other relationship type is refused when the manager resolves it, naming what it got and what is supported. `BelongsToMany` and `MorphToMany` need attach and detach, which write a pivot row rather than a foreign key and need a picker over the unrelated records; those are not built yet. `HasManyThrough` cannot be created through at all. `BelongsTo`, `HasOne` and `MorphOne` are not relation-manager shaped in the first place; use a [Select](05-forms/04-select.md) with `relationship()`.

Filament accepts any relationship name and lets an unsupported one fail deep inside an action when somebody clicks it. Refusing early with a message naming the supported set is a deliberate divergence.

## What is not here yet

Attach, detach, associate and dissociate, and with them the pivot relationship types. Reordering child records within a relation. A relation manager nested inside another relation manager, which nothing structurally forbids but nothing tests either.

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
