<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The generic resource options route: a read-only GET that rebuilds the resource's schemas per
 * request and returns an async select's search results as pairs. An unknown field, a non-select
 * and a select with no async surface all 404. The app's route group guards it like every resource
 * route; submitted values stay the FormRequest's to validate, so this route never widens trust.
 */
final class SelectOptionsController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var class-string<\Oriel\Oriel\Resources\Resource>|null $resource */
        $resource = $request->route('resource');

        abort_unless(is_string($resource) && is_subclass_of($resource, Resource::class), 404);

        $field = $request->route('field');

        abort_unless(is_string($field) && $field !== '', 404);

        $search = $request->query('search');

        $pairs = $resource::searchOptions($field, is_string($search) ? trim($search) : '');

        abort_if($pairs === null, 404);

        return new JsonResponse($pairs);
    }
}
