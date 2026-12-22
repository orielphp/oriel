<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Http\Request;
use Oriel\Oriel\Pages\ReactivePayload;

/**
 * One options request. A GET names a field and asks a search. A POST names a field and carries the
 * form state: an item's select by its item path, for a search or the held values' labels, or, with
 * `table`, a modal table select asking for its table, its name kept apart by a leading `@`.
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

        $table = $post && $request->input('table') === true;

        if (! is_string($field) || $field === '' || str_starts_with($field, '@') || ($post && ($state === null || (! $table && preg_match('/^[^.]+\.\d+(\..+)?$/', $field) !== 1)))) {
            return null;
        }

        return new self(
            $table ? '@'.$field : $field,
            is_string($search) ? trim($search) : '',
            $state === null ? null : FormState::make($state),
            $post && $request->input('labels') === true,
        );
    }
}
