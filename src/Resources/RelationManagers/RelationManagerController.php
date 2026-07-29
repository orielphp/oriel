<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Resources\Resource;
use RuntimeException;

/**
 * The generic handler behind every relation manager's mutation routes
 * (ADR-0037 R1). One class serves them all, resolving which manager it acts
 * for from the `relationManager` route default, exactly as ADR-0029's shipped
 * page classes resolve their resource from the `resource` default.
 *
 * Every handler resolves the parent first and the child THROUGH it, so the
 * security boundary is structural: there is no code path here that reaches a
 * child model's own query, and therefore none that can touch a record
 * belonging to a different parent.
 */
final class RelationManagerController
{
    public function store(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);

        /** @var FormRequest $formRequest */
        $formRequest = app($manager::getStoreRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        $manager::handleRecordCreation($parent, $manager::mutateFormDataBeforeCreate($data));
        $manager::sendCreatedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The prefill read (ADR-0018 A2). Returns the child's attributes as JSON so
     * an edit modal can seed itself from the row, resolved through the parent
     * like every other handler here.
     *
     * @return array<string, mixed>
     */
    public function show(Request $request): array
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);

        return $manager::resolveRecord($parent, $this->childKey($request))->attributesToArray();
    }

    public function update(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $record = $manager::resolveRecord($parent, $this->childKey($request));

        /** @var FormRequest $formRequest */
        $formRequest = app($manager::getUpdateRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        $manager::handleRecordUpdate($record, $manager::mutateFormDataBeforeSave($data));
        $manager::sendSavedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function destroy(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);

        $manager::resolveRecord($parent, $this->childKey($request))->delete();
        $manager::sendDeletedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * Bulk delete over the ADR-0019/0022 envelope. The keys are resolved
     * against the manager's OWN table, whose query is the parent's relation and
     * whose filters read the manager's OWN query string namespace (ADR-0037
     * T1), so neither a foreign key nor the parent table's filter state can
     * widen what this deletes.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $table = $manager::getTable($parent);

        $validated = $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        $relation = $manager::getRelationship($parent);

        if ($validated['mode'] === 'all') {
            // Resolve fresh from the server's own filtered query (ADR-0022 D4),
            // then subtract the client's exclude list. whereKeyNot can only
            // shrink the set, so a fabricated deselected key excludes nothing.
            $keys = array_values(array_diff(
                $table->matchingKeys($request),
                array_map(strval(...), $validated['deselected'] ?? []),
            ));
        } else {
            /** @var list<string> $keys */
            $keys = array_values($validated['records'] ?? []);
        }

        $deleted = $keys === [] ? 0 : $relation->whereKey($keys)->delete();

        // AFTER the delete, never before: reconciliation resolves against the
        // state the action left behind, so running it first would hand back the
        // rows this just removed (ADR-0026 D4). This is the one bulk handler
        // Oriel owns, and it is a bulk DELETE, which is the case the whole
        // record exists for: without it every deleted key stays selected, the
        // banner keeps counting them, and the next bulk action posts keys the
        // server has to throw away.
        $table->reconcileSelection($request);

        $manager::sendBulkDeletedNotification(is_numeric($deleted) ? (int) $deleted : 0);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The manager and resource this request acts for, from the route defaults
     * that ::routes() stamped on every relation route.
     *
     * @return array{class-string<RelationManager>, class-string<resource>}
     */
    private function context(Request $request): array
    {
        $manager = $request->route()?->defaults['relationManager'] ?? null;
        $resource = $request->route()?->defaults['resource'] ?? null;

        if (! is_string($manager) || ! is_subclass_of($manager, RelationManager::class)) {
            throw new RuntimeException('This route carries no relationManager default; register it through YourRelationManager::routes().');
        }

        if (! is_string($resource) || ! is_subclass_of($resource, Resource::class)) {
            throw new RuntimeException('This route carries no resource default; register it through YourRelationManager::routes().');
        }

        return [$manager, $resource];
    }

    private function childKey(Request $request): string
    {
        $key = $request->route('child');

        if (! is_string($key)) {
            throw new RuntimeException('This route expects a {child} parameter; register it through YourRelationManager::routes().');
        }

        return $key;
    }
}
