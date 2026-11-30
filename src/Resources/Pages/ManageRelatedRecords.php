<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\BulkAction;
use RuntimeException;

/**
 * v5's ManageRelatedRecords: a record's related records on a page of their own, under the record's
 * url (`/{record}/{relationship}`), titled "Manage {record title} {relationship title}". Its table,
 * form and infolist are a relation manager's, named by `$relationManager`, so its actions post to
 * that manager's routes, which are scoped to the owning record (register them with the manager's
 * `routes()`). Declared in the resource's `getPages()` under any name besides the four.
 */
class ManageRelatedRecords extends Page
{
    use InteractsWithHeader;
    use InteractsWithRecord;
    use InteractsWithResource {
        getDefaultActionAuthorizationResponse as resourceActionAuthorizationResponse;
    }

    /** @var class-string<RelationManager> */
    protected static string $relationManager;

    #[\Override]
    protected static ?string $navigationIcon = 'layers';

    /** @return class-string<RelationManager> */
    public static function getRelationManager(): string
    {
        return static::$relationManager ?? throw new RuntimeException(sprintf('%s must name its static $relationManager.', static::class));
    }

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        // The page's own table draws with it, as v5's does; a manager's lazy load is for a table
        // below a record's form.
        return $this->withHeader([static::getRelationManager()::getDeclaredTable($this->getRecord())->deferLoading(false)]);
    }

    /** v5's `canAccess()`: the related model's `viewAny`. */
    #[\Override]
    protected function authorizeAccess(): void
    {
        abort_unless(static::getRelationManager()::canViewAny($this->getRecord()), 403);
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
        $record = $action->getRecord();

        if ($ability === null) {
            return null;
        }

        if ($record === $this->getRecord() || ($record === null && ! $action instanceof BulkAction)) {
            return $this->resourceActionAuthorizationResponse($action);
        }

        $manager = static::getRelationManager();
        $owner = $this->getRecord();

        if ($ability === 'view') {
            return $record !== null && $manager::canView($owner, $record) ? Response::allow() : Response::deny();
        }

        if ($manager::isReadOnly()) {
            return Response::deny();
        }

        $resource = $this->resource($this->request());

        return self::authorizationResponse(static function () use ($resource, $manager, $owner, $ability, $record): void {
            $resource::authorizeWrite('update', $owner);
            $manager::authorizeMutation($owner, $ability, $record);
        });
    }

    /** As v5's, for a reader the related model's `viewAny` allows. */
    #[\Override]
    public static function getSubNavigationUrl(array $parameters = []): ?string
    {
        return static::recordPageUrl($parameters, static fn (string $resource, Model $record): bool => static::getRelationManager()::canViewAny($record));
    }

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::getRelationManager()::getTitle();
    }

    #[\Override]
    public function getBreadcrumb(): string
    {
        return static::$breadcrumb ?? static::getRelationManager()::getTitle();
    }

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.manage_related_title', [
            'label' => $this->getRecordTitle(),
            'relationship' => static::getRelationManager()::getTitle(),
        ]);
    }

    /** The page's path under the record, the manager's slug, where its routes sit too. */
    public static function getRelativeRouteSegment(): string
    {
        return static::getRelationManager()::getSlug();
    }
}
