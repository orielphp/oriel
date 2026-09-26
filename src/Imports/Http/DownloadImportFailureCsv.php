<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Oriel\Oriel\Imports\Models\Import;
use Symfony\Component\HttpFoundation\Response;

/**
 * v5's failed rows download. Only the import's own uploader downloads it, or whoever an
 * ImportPolicy's view() lets; the signed link names the guard the import was made under.
 */
final class DownloadImportFailureCsv
{
    public function __invoke(Request $request, string $import): Response
    {
        $guard = $request->hasValidSignature(absolute: false) ? $request->query('authGuard') : null;
        $auth = auth(is_string($guard) ? $guard : null);

        abort_unless($auth->check(), 401);

        $user = $auth->user();
        $model = Import::query()->findOrFail($import);

        $policy = Gate::getPolicyFor($model);

        if (is_object($policy) && method_exists($policy, 'view')) {
            Gate::forUser($user)->authorize('view', $model);
        } else {
            // v5's is(): the owner's model and table as well as its key, so another guard's user
            // holding the same id is not the owner.
            abort_unless($user instanceof Model && $model->user()->is($user), 403);
        }

        return $model->importer::getFailedRowsDownloader()($model);
    }
}
