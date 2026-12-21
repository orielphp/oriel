<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Infolist;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Components\ViewAction;
use Oriel\Oriel\Support\PanelsRenderHook;
use RuntimeException;

/**
 * v5's ManageRelatedRecords: a record's related records on a page of their own, under the record's
 * url (`/{record}/{relationship}`), titled "Manage {record title} {relationship title}". Declared in
 * the resource's `getPages()` under any name besides the four, in either of two forms.
 *
 * v5's own: the page declares `$relationship`, `table()`, `form()` and `infolist()`. Its table is
 * the owner's relation, so its row actions find only the owner's children, and its presets run on
 * the page's call route: CreateAction saves through the relation, Create, Edit and View draw
 * `form()` and `infolist()` unless they declare a schema (ADR-0167 amendment 3).
 *
 * Oriel's: the page names a relation manager (`$relationManager`) and draws its table, form and
 * infolist, its actions posting to that manager's routes, scoped to the owning record (register
 * them with the manager's `routes()`).
 *
 * Either way a write asks the owner's `update`, then the related model's own ability.
 */
class ManageRelatedRecords extends Page
{
    use InteractsWithHeader;
    use InteractsWithRecord {
        getDefaultActionSuccessRedirectUrl as recordDefaultActionSuccessRedirectUrl;
    }
    use InteractsWithResource {
        getDefaultActionAuthorizationResponse as resourceActionAuthorizationResponse;
    }

    /** @var class-string<RelationManager> */
    protected static string $relationManager;

    /** v5's: the owner's relation this page manages, when it names no manager. */
    protected static string $relationship;

    protected static ?string $relationshipTitle = null;

    #[\Override]
    protected static ?string $navigationIcon = 'layers';

    /** @return class-string<RelationManager> */
    public static function getRelationManager(): string
    {
        return static::$relationManager ?? throw new RuntimeException(sprintf('%s must name its static $relationManager, or declare v5\'s $relationship.', static::class));
    }

    private static function namesRelationManager(): bool
    {
        return isset(static::$relationManager) || ! isset(static::$relationship);
    }

    public static function getRelationshipName(): string
    {
        return self::namesRelationManager() ? static::getRelationManager()::getRelationshipName() : static::$relationship;
    }

    /** v5's: `$relationshipTitle`, else the relationship's name in words. */
    public static function getRelationshipTitle(): string
    {
        if (self::namesRelationManager()) {
            return static::getRelationManager()::getTitle();
        }

        return static::$relationshipTitle ?? Str::of(static::$relationship)->kebab()->replace('-', ' ')->ucwords()->toString();
    }

    /** @return Relation<Model, Model, mixed> */
    public function getRelationship(): Relation
    {
        $relationship = $this->getRecord()->{static::getRelationshipName()}();

        return $relationship instanceof Relation ? $relationship : throw new RuntimeException(sprintf('%s::$relationship names "%s", which is not a relation of %s.', static::class, static::getRelationshipName(), $this->getRecord()::class));
    }

    /** v5's own form: the page's table, receiving one already scoped to the owner's relation. */
    public function table(Table $table): Table
    {
        return $table;
    }

    /** v5's own form: the fields Create and Edit draw. */
    public function form(Form $form): Form
    {
        return $form;
    }

    /** v5's own form: the entries View draws. */
    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist;
    }

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        // The page's own table draws with it, as v5's does; a manager's lazy load is for a table
        // below a record's form.
        if (self::namesRelationManager()) {
            return $this->withHeader($this->aroundTable(static::getRelationManager()::getTable($this->getRecord())->deferLoading(false)));
        }

        $relationship = $this->getRelationship();
        $table = $this->table(Table::make(Str::kebab(static::$relationship))->query($relationship->getQuery()->select($relationship->getRelated()->getTable().'.*')))->defaultRecordAction();
        $this->withDefaultSchemas($table->actionSearchChildren());

        return $this->withHeader($this->aroundTable($table));
    }

    /** @return list<Component> */
    private function aroundTable(Table $table): array
    {
        return [...$this->hooked(PanelsRenderHook::ResourcePagesManageRelatedRecordsTableBefore), $table, ...$this->hooked(PanelsRenderHook::ResourcePagesManageRelatedRecordsTableAfter)];
    }

    /**
     * v5's `getDefaultActionSchemaResolver()` and `getDefaultActionRelationship()`: Create and Edit
     * with no schema of their own draw form(), View infolist(), and Create saves through the
     * owner's relation.
     *
     * @param  array<Component>  $components
     */
    private function withDefaultSchemas(array $components): void
    {
        foreach ($components as $component) {
            if ($component instanceof CreateAction && ! $component->hasRelationship()) {
                $component->relationship(fn (): Relation => $this->getRelationship());
            }

            if (($component instanceof CreateAction || $component instanceof EditAction) && ! $component->opensModal()) {
                $component->schema($this->form(Form::make())->getComponents());
            }

            if ($component instanceof ViewAction && ! $component->opensModal() && ($entries = $this->infolist(Infolist::make())->getComponents() ?: $this->form(Form::make())->getComponents()) !== []) {
                $component->schema($entries);
            }

            $this->withDefaultSchemas($component->actionSearchChildren());
        }
    }

    /** v5's `canAccess()`: the related model's `viewAny`. */
    #[\Override]
    protected function authorizeAccess(): void
    {
        abort_unless(self::canViewRelated($this->getRecord()), 403);
    }

    private static function canViewRelated(Model $owner, ?Model $record = null): bool
    {
        if (self::namesRelationManager()) {
            return $record === null ? static::getRelationManager()::canViewAny($owner) : static::getRelationManager()::canView($owner, $record);
        }

        return PolicyCheck::allows($record === null ? 'viewAny' : 'view', $record ?? $owner->{static::$relationship}()->getRelated()::class);
    }

    /** The related model's own ability for a write, after the owner's `update`. */
    private function authorizeRelated(string $ability, ?Model $record): void
    {
        if (self::namesRelationManager()) {
            static::getRelationManager()::authorizeMutation($this->getRecord(), $ability, $record);

            return;
        }

        PolicyCheck::authorize($ability, $record ?? $this->getRelationship()->getRelated()::class);
    }

    /**
     * v5's `ManageRelatedRecords::getDefaultActionAuthorizationResponse()`: a preset on the
     * manager's table asks as the manager's own routes do (the read only refusal, the owner's
     * `update`, then the manager's check; `view` through its view check). On the owner it asks the
     * resource, as the other record pages do.
     */
    #[\Override]
    public function getDefaultActionAuthorizationResponse(Action $action): ?Response
    {
        $ability = self::presetAbility($action);
        $record = $action->getRecord() instanceof Model ? $action->getRecord() : null;

        if ($ability === null) {
            return null;
        }

        if ($record === $this->getRecord() || ($record === null && ! $action instanceof BulkAction && ! $action instanceof CreateAction)) {
            return $this->resourceActionAuthorizationResponse($action);
        }

        $owner = $this->getRecord();

        if ($ability === 'view') {
            return $record !== null && self::canViewRelated($owner, $record) ? Response::allow() : Response::deny();
        }

        if (self::namesRelationManager() && static::getRelationManager()::isReadOnly()) {
            return Response::deny();
        }

        $resource = $this->resource($this->request());

        return self::authorizationResponse(function () use ($resource, $owner, $ability, $record): void {
            $resource::authorizeWrite('update', $owner);
            $this->authorizeRelated($ability, $record);
        });
    }

    /** v5's (`ManageRelatedRecords.php:235-246`): the owner's title, never a CreateAction's. */
    #[\Override]
    public function getDefaultActionRecordTitle(Action $action): ?string
    {
        return $action instanceof CreateAction ? null : $this->getRecordTitle();
    }

    /** v5's (`ManageRelatedRecords.php:248-255`): an action on the related records stays on the page. */
    #[\Override]
    public function getDefaultActionSuccessRedirectUrl(Action $action): ?string
    {
        return $action->getRecord() === $this->getRecord() ? $this->recordDefaultActionSuccessRedirectUrl($action) : null;
    }

    /** v5's: a bulk preset asks each related record's own ability. */
    #[\Override]
    public function getDefaultActionIndividualRecordAuthorizationResponseResolver(Action $action): ?\Closure
    {
        $ability = self::presetAbility($action);

        if (! $action instanceof BulkAction || $ability === null) {
            return null;
        }

        $ability = Str::beforeLast($ability, 'Any');

        return fn (Model $record): Response => self::authorizationResponse(fn () => $this->authorizeRelated($ability, $record));
    }

    /** As v5's, for a reader the related model's `viewAny` allows. */
    #[\Override]
    public static function getSubNavigationUrl(array $parameters = []): ?string
    {
        return static::recordPageUrl($parameters, static fn (string $resource, Model $record): bool => self::canViewRelated($record));
    }

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::getRelationshipTitle();
    }

    #[\Override]
    public function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? static::getRelationshipTitle();
    }

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.manage_related_title', [
            'label' => $this->getRecordTitle(),
            'relationship' => static::getRelationshipTitle(),
        ]);
    }

    /** The page's path under the record, the manager's slug, where its routes sit too. */
    public static function getRelativeRouteSegment(): string
    {
        return self::namesRelationManager() ? static::getRelationManager()::getSlug() : Str::kebab(static::$relationship);
    }
}
