<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\CreateAction;
use Oriel\Oriel\Schema\Components\DeleteAction;
use Oriel\Oriel\Schema\Components\DeleteBulkAction;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\ForceDeleteAction;
use Oriel\Oriel\Schema\Components\ForceDeleteBulkAction;
use Oriel\Oriel\Schema\Components\ReplicateAction;
use Oriel\Oriel\Schema\Components\RestoreAction;
use Oriel\Oriel\Schema\Components\RestoreBulkAction;
use Oriel\Oriel\Schema\Components\ViewAction;
use RuntimeException;

/**
 * The generic page classes resolve their resource from the "resource" route default
 * Resource::routes() stamps on every route. The request is a parameter rather than Page::request()
 * because the mutation handlers (store, update, destroy) are invoked as plain controller methods,
 * not through Page::__invoke. Every page method asks for its resource first, so a nested
 * resource's parent boundary is entered here, before anything of the child is read.
 */
trait InteractsWithResource
{
    /**
     * @return class-string<resource>
     */
    protected function resource(Request $request): string
    {
        $resource = $request->route('resource');

        if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
            throw new RuntimeException(sprintf(
                '%s expects a "resource" route default naming a %s subclass; register the route through YourResource::routes().',
                static::class,
                Resource::class,
            ));
        }

        $resource::enterParentBoundary();

        return $resource;
    }

    #[\Override]
    public function renderHookResource(): ?string
    {
        $resource = $this->request()->route('resource');

        return is_string($resource) && is_subclass_of($resource, Resource::class) ? $resource : null;
    }

    /**
     * v5's `Resources\Pages\Page::getDefaultActionAuthorizationResponse()`: a preset asks the
     * resource's ability for its record (`update` for EditAction, `view`, `delete`, `replicate`,
     * `forceDelete`, `restore`, and the `*Any` abilities for the bulk forms), through the resource's
     * write check for its own model and through the record's policy for another model's.
     */
    public function getDefaultActionAuthorizationResponse(Action $action): ?Response
    {
        $ability = self::presetAbility($action);

        if ($ability === null) {
            return null;
        }

        $resource = $this->resource($this->request());
        // A records() row's array has no policy.
        $record = $action->getRecord() instanceof Model ? $action->getRecord() : null;

        return self::authorizationResponse(static fn () => match (true) {
            $record !== null && ! is_a($record, $resource::getModel()) => PolicyCheck::authorize($ability, $record),
            $ability === 'view' => PolicyCheck::authorize('view', $record ?? $resource::getModel()),
            default => $resource::authorizeWrite($ability, $record),
        });
    }

    /**
     * v5's (`Resources/Pages/Page.php:384-387`): an action no table holds works on the resource's model.
     *
     * @return class-string<Model>
     */
    public function getDefaultActionModel(Action $action): ?string
    {
        return $this->resource($this->request())::getModel();
    }

    /**
     * v5's (`Resources/Pages/Page.php:406-434`): an EditAction on any page but the edit page links
     * to the edit page, a ViewAction on any page but the view page to the view page, for the record
     * it holds, where the resource declares that page and the action's model is the resource's.
     * A list gives its rows' actions this url itself.
     */
    public function getDefaultActionUrl(Action $action): ?string
    {
        $resource = $this->resource($this->request());
        $record = $action->getRecord();
        $page = match (true) {
            $action instanceof EditAction && ! $this instanceof EditRecord => 'edit',
            $action instanceof ViewAction && ! $this instanceof ViewRecord => 'view',
            default => null,
        };

        return $page !== null && $record instanceof Model && is_a($record, $resource::getModel()) && $resource::hasPage($page)
            ? $resource::getUrl($page, ['record' => $record])
            : null;
    }

    /** v5's: the bulk presets' `authorizeIndividualRecords(true)` asks each record's own ability. */
    public function getDefaultActionIndividualRecordAuthorizationResponseResolver(Action $action): ?Closure
    {
        $ability = match (true) {
            $action instanceof DeleteBulkAction => 'delete',
            $action instanceof ForceDeleteBulkAction => 'forceDelete',
            $action instanceof RestoreBulkAction => 'restore',
            default => null,
        };

        if ($ability === null) {
            return null;
        }

        $resource = $this->resource($this->request());

        return static fn (Model $record): Response => self::authorizationResponse(static fn () => $resource::authorizeWrite($ability, $record));
    }

    protected static function presetAbility(Action $action): ?string
    {
        return match (true) {
            $action instanceof CreateAction => 'create',
            $action instanceof EditAction => 'update',
            $action instanceof ViewAction => 'view',
            $action instanceof DeleteAction => 'delete',
            $action instanceof ReplicateAction => 'replicate',
            $action instanceof ForceDeleteAction => 'forceDelete',
            $action instanceof RestoreAction => 'restore',
            $action instanceof DeleteBulkAction => 'deleteAny',
            $action instanceof ForceDeleteBulkAction => 'forceDeleteAny',
            $action instanceof RestoreBulkAction => 'restoreAny',
            default => null,
        };
    }

    /** A check that throws, read as the Response v5's ability methods answer. */
    protected static function authorizationResponse(Closure $authorize): Response
    {
        try {
            $authorize();
        } catch (AuthorizationException $exception) {
            return Response::deny($exception->getMessage(), $exception->getCode());
        }

        return Response::allow();
    }
}
