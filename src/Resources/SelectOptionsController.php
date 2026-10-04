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
 *
 * The optional {record} segment names a resource page's record (an edit page's select), and the
 * "action" and "row" query parameters together name a table row action's own record (a row
 * modal's select), resolved through the table's query rather than a bare find.
 */
final class SelectOptionsController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var class-string<\Oriel\Oriel\Resources\Resource>|null $resource */
        $resource = $request->route('resource');

        abort_unless(is_string($resource) && is_subclass_of($resource, Resource::class), 404);

        $resource::enterParentBoundary();

        $field = $request->route('field');

        abort_unless(is_string($field) && $field !== '', 404);

        $search = $request->query('search');
        $record = $request->route('record');
        $rowAction = $request->query('action');
        $row = $request->query('row');

        $pairs = $resource::searchOptions(
            $field,
            is_string($search) ? trim($search) : '',
            is_string($record) ? $record : null,
            is_string($rowAction) ? $rowAction : null,
            is_string($row) ? $row : null,
        );

        abort_if($pairs === null, 404);

        return new JsonResponse($pairs);
    }
}
