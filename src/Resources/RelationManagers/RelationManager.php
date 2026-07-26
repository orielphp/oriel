<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use RuntimeException;

/**
 * A relation manager: the child records of one parent record, as a Table with
 * its own state and its own mutation endpoints (ADR-0037 R1).
 *
 * Filament v5's RelationManager is a Livewire component, which is the one thing
 * this substrate cannot reproduce: there is no warm component to hold state
 * across requests. What survives the translation is the anatomy, verified live
 * against v5.x — the static $relationship, table(), an optional form(), and the
 * relationship types it will manage — and what replaces the component is a set
 * of parent-scoped routes plus the ADR-0037 T1 table identity.
 *
 * ADR-0029 found a Resource to be protocol-invisible composition and asked
 * whether the collapse earned a class. A relation manager clears that bar for a
 * reason a Resource did not have: it owns a SECURITY BOUNDARY. Every child is
 * resolved through its parent's own relation, so a child id belonging to a
 * different parent is a 404 by construction rather than by an app remembering
 * to scope its query. That check is the thing a hand-rolled pattern forgets,
 * and forgetting it leaks another parent's rows.
 *
 * PLACEMENT IS THE AUTHOR'S (ADR-0037 R3). There is no auto-placement and no
 * nested-table node: getTable() returns an ordinary Table the author puts
 * wherever they want in content(), including inside a Section or a Tab. This
 * corrects the parity report's long-standing claim that relation managers need
 * a new node type; a Table has always nested.
 */
/**
 * @phpstan-consistent-constructor
 */
abstract class RelationManager
{
    /**
     * The parent's relationship method name (v5's property, same name). A
     * relation manager without one cannot resolve anything.
     */
    protected static string $relationship;

    /**
     * The FormRequest classes guarding the mutation routes, following the
     * ADR-0029 R3 convention rather than inventing a second validation story.
     * Named for the routes they guard, and required at registration.
     */
    protected static ?string $storeRequest = null;

    protected static ?string $updateRequest = null;

    /** The child table. Receives a Table already scoped, identified, and named. */
    abstract public function table(Table $table): Table;

    /**
     * The child form, used by the create and edit modal actions. Optional
     * exactly as v5's is: a relation manager whose rows are edited some other
     * way (or not at all) returns the builder untouched.
     */
    public function form(Form $form): Form
    {
        return $form;
    }

    public static function getRelationshipName(): string
    {
        if (! isset(static::$relationship) || static::$relationship === '') {
            throw new RuntimeException(sprintf(
                '%s must declare a $relationship naming the parent method it manages.',
                static::class,
            ));
        }

        return static::$relationship;
    }

    /**
     * The query string identity this manager's table takes (ADR-0037 T1),
     * mirroring v5, which auto-assigns Str::lcfirst(class_basename(static::class))
     * to every relation manager so two managers on one page never collide.
     *
     * Ours is the relationship name rather than the class basename, because it
     * is what an author reads in the URL and it is already unique per parent:
     * two managers of the same relationship on one page would be the same
     * table twice. Override for a URL that reads better.
     */
    public static function getQueryStringIdentifier(): string
    {
        return Str::camel(static::getRelationshipName());
    }

    /** The URL segment this manager's routes sit under. */
    public static function getSlug(): string
    {
        return Str::kebab(static::getRelationshipName());
    }

    /**
     * The parent's relation instance, with the v1 type refusal.
     *
     * v5 accepts any relationship name and lets an unsupported one die deep
     * inside an action as a TypeError at click time (its AttachAction merely
     * assert()s). Refusing at construction with the supported list named is the
     * doctrine's "parity is the floor" applied: same capability, better failure.
     *
     * @return HasMany<Model, Model>|MorphMany<Model, Model>
     */
    public static function getRelationship(Model $parent): HasMany|MorphMany
    {
        $name = static::getRelationshipName();

        if (! method_exists($parent, $name)) {
            throw new InvalidArgumentException(sprintf(
                'The relation manager %s names the relationship "%s", which %s does not define.',
                static::class,
                $name,
                $parent::class,
            ));
        }

        $relation = $parent->{$name}();

        if (! $relation instanceof HasMany && ! $relation instanceof MorphMany) {
            throw new InvalidArgumentException(sprintf(
                'The relation manager %s manages "%s", which is a %s. v1 manages HasMany and MorphMany only; attach/detach for the pivot relationships is not shipped.',
                static::class,
                $name,
                $relation instanceof Relation ? class_basename($relation) : get_debug_type($relation),
            ));
        }

        return $relation;
    }

    /**
     * THE accessor, following the ADR-0029 M3 getTable() precedent: the one
     * place the child table is built, so a page render and a bulk route
     * resolving select-all-matching cannot drift.
     *
     * The Table arrives already scoped to the parent's own relation, already
     * carrying its query string identity, and — this is the part that matters —
     * unable to see a sibling parent's rows, because the query IS the relation.
     */
    public static function getTable(Model $parent): Table
    {
        return (new static)->table(
            Table::make(static::getSlug())
                ->queryStringIdentifier(static::getQueryStringIdentifier())
                ->query(static::getRelationship($parent)->getQuery()),
        );
    }

    /**
     * THE SECURITY BOUNDARY (ADR-0037 R1). A child is resolved through its
     * parent's relation, never through the child model's own query, so a key
     * belonging to a different parent raises ModelNotFoundException and Laravel
     * renders the same 404 as a key that does not exist at all. The two cases
     * are deliberately indistinguishable to the caller: telling them apart
     * would confirm the existence of another parent's record.
     */
    public static function resolveRecord(Model $parent, int|string $key): Model
    {
        return static::getRelationship($parent)->findOrFail($key);
    }

    /**
     * Registers the parent-scoped mutation endpoints beneath a resource, called
     * from the application's own routes file so the surrounding group owns the
     * middleware, exactly as Resource::routes() is.
     *
     * The shape is /{resource-slug}/{record}/{relationship-slug}/{child}. The
     * parameter names `record` (the parent) and `child` are reserved on these
     * routes, extending ADR-0029's reservation of `record` and `resource`
     * rather than inventing a per-resource parameter name. Route names are
     * {resource-slug}.{relationship-slug}.{action}.
     *
     * Every route carries the manager class as a `relationManager` default, the
     * same mechanism that lets ADR-0029's generic page classes serve any
     * resource.
     *
     * The prefix defaults to the resource's slug and is overridable for the
     * same reason Resource::routes()'s is: an application may path a resource
     * somewhere other than its slug, and the child routes have to follow the
     * parent's actual path. Route NAMES stay keyed on the slug either way, so
     * getUrl() resolves identically however the paths are prefixed.
     *
     * @param  class-string<resource>  $resource
     */
    public static function routes(string $resource, ?string $prefix = null): void
    {
        // Fail fast at registration rather than at first submit, the ADR-0029
        // R3 rule. Both mutation routes always bind, so both requests are
        // always required.
        static::getStoreRequest();
        static::getUpdateRequest();

        $slug = $resource::getSlug();
        $relation = static::getSlug();
        $manager = static::class;
        $name = "{$slug}.{$relation}";

        Route::prefix(($prefix ?? $slug)."/{record}/{$relation}")
            ->group(static function () use ($name, $manager, $resource): void {
                Route::post('/', [RelationManagerController::class, 'store'])
                    ->name("{$name}.store")->defaults('relationManager', $manager)->defaults('resource', $resource);

                // Before {child}, so the literal segment is not swallowed by a
                // child keyed "bulk-destroy" (the ADR-0036 E4 ordering lesson).
                Route::post('/bulk-destroy', [RelationManagerController::class, 'bulkDestroy'])
                    ->name("{$name}.bulkDestroy")->defaults('relationManager', $manager)->defaults('resource', $resource);

                // The ADR-0018 A2 prefill target: an edit modal whose
                // prefill() reuses its action url content-negotiates that url
                // to JSON, which means the PUT path needs a GET twin. It
                // resolves the child through the parent exactly as the
                // mutations do, so prefill cannot read across the boundary
                // either.
                Route::get('/{child}', [RelationManagerController::class, 'show'])
                    ->name("{$name}.show")->defaults('relationManager', $manager)->defaults('resource', $resource);

                Route::put('/{child}', [RelationManagerController::class, 'update'])
                    ->name("{$name}.update")->defaults('relationManager', $manager)->defaults('resource', $resource);

                Route::delete('/{child}', [RelationManagerController::class, 'destroy'])
                    ->name("{$name}.destroy")->defaults('relationManager', $manager)->defaults('resource', $resource);
            });
    }

    /**
     * A mutation URL for this manager, relative like every URL the wire
     * carries. The parent is bound now; the child, where the action takes one,
     * stays as the {key} placeholder the row action substitutes per record.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getUrl(string $resource, string $action, Model $parent): string
    {
        $known = ['store', 'show', 'update', 'destroy', 'bulkDestroy'];

        if (! in_array($action, $known, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown relation manager action "%s"; known actions are "%s".',
                $action,
                implode('", "', $known),
            ));
        }

        $parameters = ['record' => $parent->getKey()];

        if ($action === 'show' || $action === 'update' || $action === 'destroy') {
            // The literal placeholder the row action substitutes per row, kept
            // unencoded so it survives route() (ADR-0033's {key} convention).
            $parameters['child'] = '__KEY__';
        }

        $url = route("{$resource::getSlug()}.".static::getSlug().".{$action}", $parameters, absolute: false);

        return str_replace('__KEY__', '{key}', $url);
    }

    /** @return class-string<FormRequest> */
    public static function getStoreRequest(): string
    {
        return static::requireRequest(static::$storeRequest, 'storeRequest');
    }

    /** @return class-string<FormRequest> */
    public static function getUpdateRequest(): string
    {
        return static::requireRequest(static::$updateRequest, 'updateRequest');
    }

    /**
     * The v5-named mutation hooks, matching ADR-0029 R3 so a relation
     * manager's mutation story reads identically to a resource's.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeSave(array $data): array
    {
        return $data;
    }

    /**
     * Creates the child THROUGH the relation, so the foreign key is set by
     * Eloquent and a client-supplied parent id in the payload cannot reparent
     * the record.
     *
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordCreation(Model $parent, array $data): Model
    {
        return static::getRelationship($parent)->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update($data);

        return $record;
    }

    /**
     * Where a mutation lands. The parent's edit page, because that is where the
     * relation table the author placed actually lives.
     *
     * @param  class-string<resource>  $resource
     */
    public static function getRedirectUrl(string $resource, Model $parent): string
    {
        return $resource::getUrl('edit', ['record' => $parent]);
    }

    public static function sendCreatedNotification(): void
    {
        Notification::make()->title((string) trans('oriel::resources.created'))->success()->send();
    }

    public static function sendSavedNotification(): void
    {
        Notification::make()->title((string) trans('oriel::resources.saved'))->success()->send();
    }

    public static function sendDeletedNotification(): void
    {
        Notification::make()->title((string) trans('oriel::resources.deleted'))->success()->send();
    }

    /**
     * The count is the SERVER's, resolved fresh from its own filtered query,
     * never the effective count the client showed in the confirm dialog
     * (ADR-0022 D4). The two can diverge under a concurrent writer, and the
     * server's number is the one that is true.
     */
    public static function sendBulkDeletedNotification(int $count): void
    {
        Notification::make()
            ->title((string) trans('oriel::resources.bulk_deleted', ['count' => $count]))
            ->success()
            ->send();
    }

    /**
     * @param  class-string<resource>  $resource
     */
    public static function redirectAfterMutation(string $resource, Model $parent): RedirectResponse
    {
        return redirect()->to(static::getRedirectUrl($resource, $parent));
    }

    /**
     * Resolves the parent from the reserved {record} parameter through the
     * RESOURCE's own resolveRecord, so a parent-level scope or custom key
     * column the app already declared applies here too.
     *
     * @param  class-string<resource>  $resource
     */
    public static function resolveParent(string $resource, Request $request): Model
    {
        $key = $request->route('record');

        if (! is_string($key)) {
            throw new RuntimeException(sprintf(
                '%s expects a {record} route parameter; register the route through %s::routes().',
                static::class,
                static::class,
            ));
        }

        return $resource::resolveRecord($key);
    }

    /**
     * @return class-string<FormRequest>
     */
    protected static function requireRequest(?string $class, string $property): string
    {
        if ($class === null) {
            throw new RuntimeException(sprintf(
                '%s registers mutation routes, so it must declare $%s naming a FormRequest.',
                static::class,
                $property,
            ));
        }

        /** @var class-string<FormRequest> $class */
        return $class;
    }
}
