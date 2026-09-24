<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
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

        // A container bound to a relation (ADR-0104) is saved after the child,
        // through the child's relation, as v5's CreateAction saves its form's.
        $form = self::form($manager);

        $child = $manager::handleRecordCreation($parent, $manager::mutateFormDataBeforeCreate($form->withoutRelationships($data)));
        $form->saveRelationships($child, $data);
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

        $record = $manager::resolveRecord($parent, $this->childKey($request));
        $data = [...$record->attributesToArray(), ...self::form($manager)->relationshipState($record)];

        // The pivot's own attributes, merged FLAT (ADR-0047 D3), which is both
        // v5's shape and what an edit form's field names have to be for the
        // update route to split them back out again.
        $relation = $manager::getRelationship($parent);

        if ($relation instanceof BelongsToMany) {
            $pivot = $record->getRelationValue($relation->getPivotAccessor());

            if ($pivot instanceof Model) {
                $data = [
                    ...$data,
                    ...Arr::only($pivot->attributesToArray(), $manager::getEditablePivotColumns($relation)),
                ];
            }
        }

        return $data;
    }

    public function update(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $record = $manager::resolveRecord($parent, $this->childKey($request));

        /** @var FormRequest $formRequest */
        $formRequest = app($manager::getUpdateRequest());

        /** @var array<string, mixed> $validated */
        $validated = $formRequest->validated();
        $form = self::form($manager);
        $data = $manager::mutateFormDataBeforeSave($form->withoutRelationships($validated));

        // The pivot half first, then the record's own (ADR-0047 D3). v5 splits
        // the same way inside EditAction; the split has to happen before the
        // record update either way, since a pivot column name reaching
        // Model::update() would be an unknown attribute on the related model.
        $relation = $manager::getRelationship($parent);

        if ($relation instanceof BelongsToMany) {
            $columns = $manager::getEditablePivotColumns($relation);

            $manager::handlePivotUpdate($relation, $record, Arr::only($data, $columns));

            $data = Arr::except($data, $columns);
        }

        $record = $manager::handleRecordUpdate($record, $data);
        $form->saveRelationships($record, $validated);
        $manager::sendSavedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The attach write (ADR-0047 D1). `recordId` is core's own envelope field
     * and is validated here beside the bulk envelope's `mode`, the ADR-0019
     * precedent; the author's pivot fields are validated by the optional
     * $attachRequest, and only the declared pivot columns survive into the
     * write, exactly as v5's `Arr::only($data, getPivotColumns())` does.
     */
    public function attach(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the attach route');

        $request->validate(['recordId' => ['required']]);

        $pivotData = [];

        if (($attachRequest = $manager::getAttachRequest()) !== null) {
            /** @var FormRequest $formRequest */
            $formRequest = app($attachRequest);

            /** @var array<string, mixed> $validated */
            $validated = $formRequest->validated();

            $pivotData = Arr::only($validated, $manager::getEditablePivotColumns($relation));
        }

        $manager::handleAttach($relation, $this->recordKeys($request), $pivotData);
        $manager::sendAttachedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The detach write. The `{child}` key is a related-model key normally and a
     * PIVOT key under the duplicates regime, which is the same thing the row's
     * own `_key` is, so the row action needs no second URL shape.
     */
    public function detach(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the detach route');

        $manager::handleDetach($relation, [$this->childKey($request)]);
        $manager::sendDetachedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function bulkDetach(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the bulk detach route');
        $table = $manager::getTable($parent);

        $keys = $this->selectedKeys($request, $table);

        $detached = $manager::handleDetach($relation, $keys);

        // AFTER the write, for the ADR-0026 D4 reason the bulk delete states.
        $table->reconcileSelection($request);

        $manager::sendBulkDetachedNotification($detached);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function associate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the associate route');

        $request->validate(['recordId' => ['required']]);

        $manager::handleAssociate($relation, $this->recordKeys($request));
        $manager::sendAssociatedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function dissociate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the dissociate route');

        $manager::handleDissociate($relation, [$this->childKey($request)]);
        $manager::sendDissociatedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function bulkDissociate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the bulk dissociate route');
        $table = $manager::getTable($parent);

        $keys = $this->selectedKeys($request, $table);

        $dissociated = $manager::handleDissociate($relation, $keys, bulk: true);

        $table->reconcileSelection($request);

        $manager::sendBulkDissociatedNotification($dissociated);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The picker's options route (ADR-0047 D2), answering the ADR-0031 pairs
     * encoding so the client is the shipped async Select. A read-only GET under
     * the app's own route-group middleware, like every other relation route.
     */
    public function pickable(Request $request): JsonResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $manager::resolveParent($resource, $request);

        $search = $request->query('search');

        return new JsonResponse(
            $manager::attachableOptions($parent, is_string($search) ? trim($search) : ''),
        );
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

        $relation = $manager::getRelationship($parent);

        if ($relation instanceof BelongsToMany && $manager::allowsDuplicates()) {
            // Under the duplicates regime a row key is a PIVOT key, so deleting
            // related models by it would delete the wrong records (ADR-0047 D4).
            // Refused loudly rather than resolved silently: a bulk DELETE that
            // guesses at what the reader selected is the wrong thing to be
            // clever about.
            throw new RuntimeException(sprintf(
                '%s allows duplicates, so its row keys are pivot keys rather than %s keys: a bulk delete cannot resolve them. Use the bulk detach route instead.',
                $manager,
                class_basename($relation->getRelated()),
            ));
        }

        $keys = $this->selectedKeys($request, $table);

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
     * The manager's own form(), the schema v5's create and edit actions use. It
     * is built only to save through (and read) its relation containers, so its
     * url is never rendered.
     *
     * @param  class-string<RelationManager>  $manager
     */
    private static function form(string $manager): Form
    {
        return (new $manager)->form(Form::make('/'));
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

    /**
     * The ADR-0019/0022 selection envelope, resolved against the manager's OWN
     * table. Lifted out of bulkDestroy unchanged so the three bulk routes cannot
     * drift: the `mode=all` path resolves fresh from the server's own filtered
     * query (ADR-0022 D4) and then subtracts the client's exclude list, which
     * can only shrink the set.
     *
     * @return list<string>
     */
    private function selectedKeys(Request $request, Table $table): array
    {
        $validated = $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        if ($validated['mode'] === 'all') {
            return array_values(array_diff(
                $table->matchingKeys($request),
                array_map(strval(...), $validated['deselected'] ?? []),
            ));
        }

        /** @var list<string> $keys */
        $keys = array_values($validated['records'] ?? []);

        return $keys;
    }

    /**
     * The picker's submitted key(s). One field name serves both the single and
     * the multiple picker, which is v5's shape too (`$data['recordId']`, with
     * the write branching on `is_array`). Non-scalars are dropped here and
     * unknown keys are dropped by the write, so neither reaches Eloquent.
     *
     * @return list<int|string>
     */
    private function recordKeys(Request $request): array
    {
        $raw = $request->input('recordId');

        $values = is_array($raw) ? $raw : [$raw];

        return array_values(array_map(
            static fn (mixed $key): int|string => is_int($key) ? $key : (string) $key,
            array_filter($values, static fn (mixed $key): bool => is_int($key) || is_string($key)),
        ));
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
