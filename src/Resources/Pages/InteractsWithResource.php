<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Http\Request;
use Oriel\Oriel\Resources\PolicyCheck;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\EditAction;
use Oriel\Oriel\Schema\Components\ReplicateAction;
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

    /**
     * v5's `getDefaultActionAuthorizationResponse()` for the presets whose closure Oriel runs: an
     * EditAction asks `update` and a ReplicateAction `replicate`, through the resource's write
     * check for its own record and through the record's policy for another model's.
     */
    #[\Override]
    protected function authorizeCall(Action $action): void
    {
        $ability = self::presetAbility($action);

        if ($ability === null) {
            return;
        }

        $resource = $this->resource($this->request());
        $record = $action->getRecord();

        $record === null || is_a($record, $resource::getModel())
            ? $resource::authorizeWrite($ability, $record)
            : PolicyCheck::authorize($ability, $record);
    }

    protected static function presetAbility(Action $action): ?string
    {
        return match (true) {
            $action instanceof EditAction => 'update',
            $action instanceof ReplicateAction => 'replicate',
            default => null,
        };
    }
}
