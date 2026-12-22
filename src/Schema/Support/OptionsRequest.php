<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Http\Request;
use Oriel\Oriel\Pages\ReactivePayload;

/**
 * One options request. A GET names a field and asks a search. A POST is an item's select: it names
 * the field by its item path and carries the form state, for a search or the held values' labels.
 *
 * @internal
 */
final readonly class OptionsRequest
{
    private function __construct(
        public string $field,
        public string $search,
        public ?FormState $state,
        public bool $labels,
    ) {}

    /**
     * Null is a request that names nothing, which the routes answer with a 404. `$parameter` is the
     * route parameter a GET names its field in.
     */
    public static function from(Request $request, string $parameter = 'field'): ?self
    {
        $post = $request->isMethod('post');
        $field = $post ? $request->input('path') : $request->route($parameter);
        $search = $post ? $request->input('search') : $request->query('search');
        $state = $post ? ReactivePayload::fromRequest($request)?->state : null;

        if (! is_string($field) || $field === '' || ($post && ($state === null || preg_match('/^[^.]+\.\d+(\..+)?$/', $field) !== 1))) {
            return null;
        }

        return new self(
            $field,
            is_string($search) ? trim($search) : '',
            $state === null ? null : FormState::make($state),
            $post && $request->input('labels') === true,
        );
    }
}
