<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Oriel\Oriel\Exports\Models\Export;
use Oriel\Oriel\Imports\Models\Import;

/**
 * The guard of an export's and an import's download: only the owner, or whoever the model's
 * policy view() lets; the signed link names the guard the row was made under.
 */
final class OwnedDownload
{
    /**
     * @template TModel of Export|Import
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     */
    public static function authorize(Request $request, string $class, string $id): Model
    {
        $guard = $request->hasValidSignature(absolute: false) ? $request->query('authGuard') : null;
        $auth = auth(is_string($guard) ? $guard : null);

        abort_unless($auth->check(), 401);

        $user = $auth->user();
        /** @var TModel $model */
        $model = $class::query()->findOrFail($id);

        $policy = Gate::getPolicyFor($model);

        if (is_object($policy) && method_exists($policy, 'view')) {
            Gate::forUser($user)->authorize('view', $model);
        } else {
            // is() compares the owner's model and table as well as its key, so another guard's user
            // holding the same id is not the owner.
            abort_unless($user instanceof Model && $model->user()->is($user), 403);
        }

        return $model;
    }
}
