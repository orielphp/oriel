<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Resources\Pages\CreateRecord;
use Oriel\Oriel\Resources\Pages\EditRecord;
use Oriel\Oriel\Resources\Pages\ListRecords;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use RuntimeException;

/**
 * ADR-0029: List, Create, and Edit from one class, renderer-invariant. A
 * Resource is pure PHP composition over the existing Form and Table builders:
 * it emits only nodes that already exist, so the wire delta is zero. The
 * static API mirrors Filament v5's Resource anatomy ($model, form(), table(),
 * getPages(), getUrl(), the label/slug derivations, the mutation hooks)
 * reshaped for the SDUI substrate: routing is plain Laravel registered by
 * routes() from the app's own routes file, and validation is owned by
 * app-supplied FormRequest classes per ADR-0005, a concept Filament does not
 * have, so $storeRequest/$updateRequest are our-extension naming.
 */
abstract class Resource
{
    /** @var class-string<Model>|null */
    protected static ?string $model = null;

    protected static ?string $slug = null;

    protected static ?string $modelLabel = null;

    protected static ?string $pluralModelLabel = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $storeRequest = null;

    /** @var class-string<FormRequest>|null */
    protected static ?string $updateRequest = null;

    /** The page names getUrl() resolves; store/update/destroy are mutation routes, not pages. */
    private const array PAGE_NAMES = ['index', 'create', 'edit'];

    /**
     * The one authored form, serving Create and Edit: the page hands in a
     * Form whose action, method, and submit-label default are already
     * applied, mirroring Filament v5's form(Schema $schema): Schema shape.
     */
    abstract public static function form(Form $form): Form;

    /**
     * The list table, receiving Table::make(static::getSlug()), mirroring
     * Filament v5's table(Table $table): Table shape.
     */
    abstract public static function table(Table $table): Table;

    /**
     * @return class-string<Model>
     */
    public static function getModel(): string
    {
        return static::$model ?? throw new RuntimeException(sprintf(
            '%s must define a static $model property.',
            static::class,
        ));
    }

    /**
     * The kebab-cased plural of the class basename minus the "Resource"
     * suffix, the Filament v5 derivation: ProjectResource resolves to
     * "projects". The slug names both the route names and the default path
     * prefix.
     */
    public static function getSlug(): string
    {
        return static::$slug ?? Str::of(class_basename(static::class))
            ->beforeLast('Resource')
            ->pluralStudly()
            ->kebab()
            ->toString();
    }

    /**
     * The lowercased headline of the model basename, the Filament v5
     * derivation: Project resolves to "project".
     */
    public static function getModelLabel(): string
    {
        return static::$modelLabel ?? Str::of(class_basename(static::getModel()))
            ->headline()
            ->lower()
            ->toString();
    }

    public static function getPluralModelLabel(): string
    {
        return static::$pluralModelLabel ?? Str::plural(static::getModelLabel());
    }

    /**
     * @return class-string<FormRequest>
     */
    public static function getStoreRequest(): string
    {
        return static::$storeRequest ?? throw new RuntimeException(sprintf(
            '%s must define a static $storeRequest FormRequest class for its store route (ADR-0005: validation is owned by the application).',
            static::class,
        ));
    }

    /**
     * @return class-string<FormRequest>
     */
    public static function getUpdateRequest(): string
    {
        return static::$updateRequest ?? throw new RuntimeException(sprintf(
            '%s must define a static $updateRequest FormRequest class for its update route (ADR-0005: validation is owned by the application).',
            static::class,
        ));
    }

    /**
     * The generic shipped pages. An app overrides this to point a page name
     * at its own subclass (the hook and getRedirectUrl() override path).
     *
     * @return array{index: class-string<ListRecords>, create: class-string<CreateRecord>, edit: class-string<EditRecord>}
     */
    public static function getPages(): array
    {
        return [
            'index' => ListRecords::class,
            'create' => CreateRecord::class,
            'edit' => EditRecord::class,
        ];
    }

    /**
     * Registers the resource's named routes through the plain Route facade.
     * Call this from a routes file, inside whatever middleware group the app
     * wants owning these screens: registration must run when route:cache
     * does, which routes files satisfy and a provider boot does not. Route
     * names are "{slug}.{index,create,store,edit,update,destroy}"; the path
     * prefix defaults to the slug. Every route carries the resource class as
     * a "resource" route default, which is what lets the generic shipped
     * page classes serve any resource, and it serializes into the route
     * cache with the route. The parameter names "record" and "resource" are
     * reserved on resource routes.
     */
    public static function routes(?string $prefix = null): void
    {
        // Fail fast at registration, not at first submit: the mutation routes
        // are about to be bound, so their FormRequest classes must exist.
        static::getStoreRequest();
        static::getUpdateRequest();

        $slug = static::getSlug();
        $pages = static::getPages();
        $resource = static::class;

        Route::prefix($prefix ?? $slug)->group(static function () use ($slug, $pages, $resource): void {
            Route::get('/', $pages['index'])->name("{$slug}.index")->defaults('resource', $resource);
            Route::get('/create', $pages['create'])->name("{$slug}.create")->defaults('resource', $resource);
            Route::post('/', [$pages['create'], 'store'])->name("{$slug}.store")->defaults('resource', $resource);
            Route::get('/{record}/edit', $pages['edit'])->name("{$slug}.edit")->defaults('resource', $resource);
            Route::put('/{record}', [$pages['edit'], 'update'])->name("{$slug}.update")->defaults('resource', $resource);
            Route::delete('/{record}', [$pages['edit'], 'destroy'])->name("{$slug}.destroy")->defaults('resource', $resource);
        });
    }

    /**
     * A page URL by name, relative like every URL the wire carries. The v5
     * name; Filament's null-means-index default is spelled as the literal
     * 'index' since there is no panel indirection here.
     *
     * @param  array<string, mixed>  $parameters
     */
    public static function getUrl(string $page = 'index', array $parameters = []): string
    {
        if (! in_array($page, self::PAGE_NAMES, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown resource page "%s"; known pages are "%s".',
                $page,
                implode('", "', self::PAGE_NAMES),
            ));
        }

        return route(static::getSlug().'.'.$page, $parameters, absolute: false);
    }

    /**
     * Resolves the {record} route parameter (ADR-0029 R2, closing the
     * ADR-0021 record-binding gap). findOrFail gives the same observable
     * 404 as implicit binding. Override for a custom key column, a scoped
     * query, or soft-delete resolution.
     */
    public static function resolveRecord(int|string $key): Model
    {
        return static::getModel()::query()->findOrFail($key);
    }

    /**
     * The v5-named hooks. Filament puts these on its per-resource generated
     * page classes; Oriel has one class, so they live here as overridable
     * statics wrapped around the default store/update handlers.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function mutateFormDataBeforeFill(array $data): array
    {
        return $data;
    }

    /**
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
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordCreation(array $data): Model
    {
        return static::getModel()::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update($data);

        return $record;
    }
}
