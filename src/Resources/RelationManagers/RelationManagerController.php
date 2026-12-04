<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\RelationManagers;

use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Actions\BulkProcessingReport;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\SoftDeleteState;
use Oriel\Oriel\Support\Exceptions\Cancel;
use Oriel\Oriel\Support\Exceptions\Halt;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The generic handler behind every relation manager's mutation routes, resolving its manager from
 * the `relationManager` route default as the generic page classes resolve their resource.
 *
 * Every handler resolves the parent first and the child through it, so the security boundary is
 * structural: no code path here reaches a child model's own query.
 */
final class RelationManagerController
{
    public function store(Request $request): SymfonyResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);

        $manager::authorizeMutation($parent, 'create');
        $this->refuseUnauthorized($manager, $resource, $parent, 'store', $request);

        Form::shareRequestContext($request, Operation::Create, null, $manager::getRelationship($parent)->getRelated()::class);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): mixed => app($manager::getStoreRequest()));
        }

        // A container bound to a relation is saved after the child, through the child's relation,
        // as v5's CreateAction saves its form's.
        $form = $manager::relationshipForm(Operation::Create, $parent)->model($manager::getRelationship($parent)->getRelated()::class);

        $completed = ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, 'store', $request), $manager::getRelationship($parent)->getRelated()->getConnection(), static function (array $named) use ($manager, $parent, $form): void {
            /** @var array<string, mixed> $data */
            $data = $named['data'];
            $child = $manager::withOwner($parent, static function () use ($manager, $parent, $form, $data): Model {
                $creating = $manager::mutateFormDataBeforeCreate($form->withoutRelationships($data));
                $relation = $manager::getRelationship($parent);

                // The pivot half first, as in v5: a pivot column name reaching the related model's
                // create() would be an unknown attribute, a SQL error on an unguarded model and a
                // silent drop on a guarded one.
                $columns = $relation instanceof BelongsToMany ? $manager::getEditablePivotColumns($relation) : [];
                $pivotData = Arr::only($creating, $columns);

                return $relation instanceof BelongsToMany && $pivotData !== []
                    ? DB::transaction(static function () use ($manager, $parent, $relation, $creating, $columns, $pivotData): Model {
                        $child = $manager::handleRecordCreation($parent, Arr::except($creating, $columns));

                        $manager::handlePivotCreation($relation, $child, $pivotData);

                        return $child;
                    })
                    : $manager::handleRecordCreation($parent, $creating);
            });

            $manager::assertReachableThroughOwner($parent, $child);

            $form->saveRelationships($child, $data);
        }, static function () use ($manager, $form): array {
            /** @var FormRequest $formRequest */
            $formRequest = app($manager::getStoreRequest());

            /** @var array<string, mixed> $data */
            $data = $formRequest->validated();

            // A forged repeater claim is refused before the write; the transaction rolls back a
            // later refusal.
            $form->validateRelationshipClaims(null, $data);

            return $data;
        });

        if (! $completed) {
            return back();
        }

        $manager::sendCreatedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /** An export action's submit: the parent's own child table starts the export. */
    public function export(Request $request): SymfonyResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->readableParent($manager, $resource, $request);
        $action = $request->route('exportAction');

        return $manager::getTable($parent)->export(is_string($action) ? $action : '', $request);
    }

    public function import(Request $request): SymfonyResponse
    {
        [$manager, $resource, $action] = $this->importContext($request);

        return $manager::getTable($this->writableParent($manager, $resource, $request))->import($action, $request);
    }

    /** An import action's file, before the submit names it. */
    public function importUpload(Request $request): JsonResponse
    {
        [$manager, $resource, $action] = $this->importContext($request);

        return $manager::getTable($this->writableParent($manager, $resource, $request))->receiveImportUpload($action, $request);
    }

    public function importExample(Request $request): StreamedResponse
    {
        [$manager, $resource, $action] = $this->importContext($request);

        return $manager::getTable($this->readableParent($manager, $resource, $request))->importExample($action);
    }

    /** @return array{0: class-string<RelationManager>, 1: class-string<resource>, 2: string} */
    private function importContext(Request $request): array
    {
        [$manager, $resource] = $this->context($request);
        $action = $request->route('importAction');

        return [$manager, $resource, is_string($action) ? $action : ''];
    }

    /**
     * The prefill read: the child's attributes as JSON so an edit modal can seed itself from the
     * row, resolved through the parent like every other handler here. Cut to the keys the modal
     * prefilling from it draws, found on the manager's table; with none found, every attribute.
     *
     * @return array<string, mixed>
     */
    public function show(Request $request): array
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->readableParent($manager, $resource, $request);

        $record = $manager::resolveRecord($parent, $this->childKey($request));

        abort_unless($manager::canView($parent, $record), 404);
        // The modal prefilling from this read is drawn hidden or disabled for the row (ADR-0163).
        abort_if($manager::getTable($parent)->refusesRowPrefill($request->decodedPath(), $this->childKey($request), $record), 403);

        // The edit preset's fill hooks run around the read that fills its modal. v5 declines to
        // open on a halt or a cancel there; the read answers 409, which the modal shows as its
        // fetch failure.
        $filling = $manager::getTable($parent)->drawnActionFor($manager::getUrl($resource, 'update', $parent), 'put', $record);

        try {
            $filling?->callBeforeFormFilled(['record' => $record]);
        } catch (Halt|Cancel) {
            abort(409);
        }

        $data = [...$record->attributesToArray(), ...$manager::relationshipForm(Operation::Edit, $parent)->model($record::class)->relationshipState($record)];

        // The pivot's own attributes merged flat, which is what an edit form's field names
        // must be for the update route to split them back out.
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

        $keys = $manager::getTable($parent)->prefillStateKeys($request->decodedPath(), $this->childKey($request));

        try {
            $filling?->callAfterFormFilled(['record' => $record]);
        } catch (Halt|Cancel) {
            abort(409);
        }

        return $keys === null ? $data : Arr::only($data, $keys);
    }

    public function update(Request $request): SymfonyResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $record = $manager::resolveRecord($parent, $this->childKey($request));

        $manager::authorizeMutation($parent, 'update', $record);
        $this->refuseUndrawn($manager, $resource, $parent, $record, 'update', $request);

        Form::shareRequestContext($request, Operation::Edit, $record);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): mixed => app($manager::getUpdateRequest()));
        }

        $form = $manager::relationshipForm(Operation::Edit, $parent)->model($manager::getRelationship($parent)->getRelated()::class);

        $completed = ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, 'update', $request, $record), $manager::getRelationship($parent)->getRelated()->getConnection(), static function (array $named) use ($manager, $parent, $form, $record): void {
            /** @var array<string, mixed> $validated */
            $validated = $named['data'];
            $record = $manager::withOwner($parent, static function () use ($manager, $parent, $form, $validated, $record): Model {
                $data = $manager::mutateFormDataBeforeSave($form->withoutRelationships($validated));

                // The pivot half first, as in v5: a pivot column name reaching
                // Model::update() would be an unknown attribute on the related model.
                $relation = $manager::getRelationship($parent);

                if ($relation instanceof BelongsToMany) {
                    $columns = $manager::getEditablePivotColumns($relation);

                    $manager::handlePivotUpdate($relation, $record, Arr::only($data, $columns));

                    $data = Arr::except($data, $columns);
                }

                return $manager::handleRecordUpdate($record, $data);
            });

            $manager::assertReachableThroughOwner($parent, $record);

            $form->saveRelationships($record, $validated);
        }, static function () use ($manager, $form, $record): array {
            /** @var FormRequest $formRequest */
            $formRequest = app($manager::getUpdateRequest());

            /** @var array<string, mixed> $validated */
            $validated = $formRequest->validated();

            // A forged repeater claim is refused before the write; the transaction rolls back a
            // later refusal.
            $form->validateRelationshipClaims($record, $validated);

            return $validated;
        }, ['record' => $record]);

        if (! $completed) {
            return back();
        }

        $manager::sendSavedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The attach write. `recordId` is core's own envelope field, validated here beside the bulk
     * envelope's `mode`; the author's pivot fields are validated by the optional $attachRequest,
     * and only declared pivot columns reach the write, as in v5.
     */
    public function attach(Request $request): SymfonyResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the attach route');

        $manager::authorizeMutation($parent, 'attach');
        $this->refuseUnauthorized($manager, $resource, $parent, 'attach', $request);

        if ($request->isAttemptingPrecognition()) {
            $attachRequest = $manager::getAttachRequest();

            return Precognition::answer($request, static function () use ($request, $attachRequest): void {
                // Not $request->validate(): under Precognition it answers success when its own
                // rules pass, before the pivot fields are judged.
                Validator::make($request->all(), $request->filterPrecognitiveRules(['recordId' => ['required']]))->validate();

                if ($attachRequest !== null) {
                    app($attachRequest);
                }
            });
        }

        $completed = ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, 'attach', $request), $relation->getRelated()->getConnection(), function (array $named) use ($manager, $relation, $request): void {
            /** @var array<string, mixed> $validated */
            $validated = $named['data'];
            $manager::handleAttach($relation, $this->recordKeys($request), Arr::only($validated, $manager::getEditablePivotColumns($relation)));
        }, static function () use ($manager, $request): array {
            $request->validate(['recordId' => ['required']]);

            if (($attachRequest = $manager::getAttachRequest()) === null) {
                return [];
            }

            /** @var FormRequest $formRequest */
            $formRequest = app($attachRequest);

            /** @var array<string, mixed> */
            return $formRequest->validated();
        });

        if (! $completed) {
            return back();
        }

        $manager::sendAttachedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The `{child}` key is a related-model key normally and a pivot key under duplicates, the same
     * thing the row's own `_key` is, so the row action needs no second URL shape.
     */
    public function detach(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the detach route');

        $keys = $this->memberKeys($manager, $resource, $parent, 'detach', $request);

        return $this->linkWrite($manager, $resource, $parent, 'detach', $request, $keys, static fn (): int => $manager::handleDetach($relation, $keys), $manager::sendDetachedNotification(...));
    }

    public function bulkDetach(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getPivotRelationship($parent, 'the bulk detach route');

        $manager::authorizeMutation($parent, 'detachAny');
        $this->refuseUnauthorized($manager, $resource, $parent, 'bulkDetach', $request);

        $table = $manager::getTable($parent);

        $keys = $this->selectedKeys($request, $table);

        $detached = 0;

        if (! $this->runBulkLinkWrite($manager, $resource, $parent, 'bulkDetach', $request, $keys, static function () use (&$detached, $manager, $relation, $keys): void {
            $detached = $manager::handleDetach($relation, $keys);
        })) {
            return back();
        }

        $table->reconcileSelection($request);

        $manager::sendBulkDetachedNotification($detached);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function associate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the associate route');

        $manager::authorizeMutation($parent, 'associate');
        $this->refuseUnauthorized($manager, $resource, $parent, 'associate', $request);

        $completed = ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, 'associate', $request), $relation->getRelated()->getConnection(), fn (): array => $manager::handleAssociate($relation, $this->recordKeys($request)), static fn (): array => $request->validate(['recordId' => ['required']]));

        if (! $completed) {
            return back();
        }

        $manager::sendAssociatedNotification();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    public function dissociate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the dissociate route');

        $keys = $this->memberKeys($manager, $resource, $parent, 'dissociate', $request);

        return $this->linkWrite($manager, $resource, $parent, 'dissociate', $request, $keys, static fn (): int => $manager::handleDissociate($relation, $keys), $manager::sendDissociatedNotification(...));
    }

    public function bulkDissociate(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $relation = $manager::getForeignKeyRelationship($parent, 'the bulk dissociate route');

        $manager::authorizeMutation($parent, 'dissociateAny');
        $this->refuseUnauthorized($manager, $resource, $parent, 'bulkDissociate', $request);

        $table = $manager::getTable($parent);

        $keys = $this->selectedKeys($request, $table);

        $dissociated = 0;

        if (! $this->runBulkLinkWrite($manager, $resource, $parent, 'bulkDissociate', $request, $keys, static function () use (&$dissociated, $manager, $relation, $keys): void {
            $dissociated = $manager::handleDissociate($relation, $keys, bulk: true);
        })) {
            return back();
        }

        $table->reconcileSelection($request);

        $manager::sendBulkDissociatedNotification($dissociated);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * The picker's options route, in the pairs encoding so the client is the shipped async Select.
     * A read-only GET under the app's own route-group middleware that asks what the write it feeds
     * asks (decision D17): the writable parent, the policy's attach or associate, and the action
     * drawn, as v5 reaches the options only through the mounted action.
     */
    public function pickable(Request $request): JsonResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $ability = $manager::getRelationship($parent) instanceof BelongsToMany ? 'attach' : 'associate';

        $manager::authorizeMutation($parent, $ability);
        $this->refuseUnauthorized($manager, $resource, $parent, $ability, $request, 'post');

        $search = $request->query('search');

        return new JsonResponse(
            $manager::attachableOptions($parent, is_string($search) ? trim($search) : ''),
        );
    }

    /**
     * The manager's own options route: a read-only GET answering its form's async selects, and its
     * table()-declared row actions' selects, as the resource options route answers a resource's.
     */
    /**
     * The manager table's lazy tab badges by tab key, evaluated only now, behind the read gate the
     * options route asks (ADR-0162). A table with no lazy badge 404s.
     */
    public function tabBadges(Request $request): JsonResponse
    {
        [$manager, $resource] = $this->context($request);

        $table = $manager::getTable($this->readableParent($manager, $resource, $request));

        abort_unless($table->hasLazyLoadedTabBadges(), 404);

        return new JsonResponse((object) $table->lazyTabBadges());
    }

    public function options(Request $request): JsonResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->readableParent($manager, $resource, $request);

        $field = $request->route('field');
        $search = $request->query('search');
        $rowAction = $request->query('action');
        $row = $request->query('row');

        abort_unless(is_string($field) && $field !== '', 404);

        $pairs = $manager::searchOptions(
            $parent,
            $field,
            is_string($search) ? trim($search) : '',
            is_string($rowAction) ? $rowAction : null,
            is_string($row) ? $row : null,
        );

        abort_if($pairs === null, 404);

        return new JsonResponse($pairs);
    }

    public function destroy(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);

        $record = $manager::resolveRecord($parent, $this->childKey($request));

        $manager::authorizeMutation($parent, 'delete', $record);
        $this->refuseUndrawn($manager, $resource, $parent, $record, 'destroy', $request);

        $action = $this->drawnAction($manager, $resource, $parent, 'destroy', $request, $record);

        $deleted = false;

        if (! ActionLifecycle::run($action, $record->getConnection(), static function () use ($record, &$deleted): void {
            $deleted = (bool) $record->delete();
        }, named: ['record' => $record])) {
            return back();
        }

        $url = ActionLifecycle::ended($action, $deleted, ['record' => $record], $manager::sendDeletedNotification(...));

        return $this->endedAt($url, $deleted, $manager, $resource, $parent);
    }

    /**
     * Bulk delete over the selection envelope. The keys are resolved against the manager's own
     * table, whose query is the parent's relation and whose filters read the manager's own query
     * string namespace, so neither a foreign key nor the parent table's filter state can widen
     * what this deletes.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);

        $manager::authorizeMutation($parent, 'deleteAny');
        $this->refuseUnauthorized($manager, $resource, $parent, 'bulkDestroy', $request);

        $table = $manager::getTable($parent);

        $relation = $manager::getRelationship($parent);

        $this->refuseDuplicateKeys($manager, $relation, 'bulk delete');

        $keys = $this->selectedKeys($request, $table);
        $deleted = 0;

        // A through relation's query joins the intermediate table, which a DELETE cannot carry, so
        // its keys are resolved through the owner first.
        $action = $this->drawnAction($manager, $resource, $parent, 'bulkDestroy', $request);
        $completed = ActionLifecycle::run($action, $relation->getRelated()->getConnection(), static function () use (&$deleted, $keys, $relation, $manager, $parent): void {
            $deleted = match (true) {
                $keys === [] => 0,
                $relation instanceof HasOneOrManyThrough => $relation->getRelated()->newQuery()->whereKey($manager::resolveRecords($parent, $keys)->map(static fn (Model $record): mixed => $record->getKey())->all())->delete(),
                default => $relation->whereKey($keys)->delete(),
            };
        }, named: $action === null ? [] : ['records' => $keys === [] ? new EloquentCollection : $manager::resolveRecords($parent, $keys)]);

        if (! $completed) {
            return back();
        }

        // After the delete, never before: reconciliation resolves against the state the action
        // left, so running it first would hand back the rows just removed. Without it every
        // deleted key stays selected, the banner keeps counting them, and the next bulk action
        // posts keys the server throws away.
        $table->reconcileSelection($request);

        $manager::sendBulkDeletedNotification(is_numeric($deleted) ? (int) $deleted : 0);

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * Restores one trashed child, the endpoint `RestoreAction` points at. The child resolves
     * through the owner's relation like every other handler here, so it is reachable only when the
     * manager opts into resolving trashed children (`recordRouteBindingWithoutScopes()`) and only
     * through its own owner.
     */
    public function restore(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $record = $manager::resolveRecord($parent, $this->childKey($request));

        $this->refuseUnlessTrashed($record, 'restored');

        $manager::authorizeMutation($parent, 'restore', $record);
        $this->refuseUndrawn($manager, $resource, $parent, $record, 'restore', $request);

        $action = $this->drawnAction($manager, $resource, $parent, 'restore', $request, $record);

        $restored = false;

        if (! ActionLifecycle::run($action, $record->getConnection(), static function () use ($record, &$restored): void {
            $restored = SoftDeleteState::restore($record);
        }, named: ['record' => $record])) {
            return back();
        }

        $url = ActionLifecycle::ended($action, $restored, ['record' => $record], $manager::sendRestoredNotification(...));

        return $this->endedAt($url, $restored, $manager, $resource, $parent);
    }

    /** Permanently removes one trashed child, the endpoint `ForceDeleteAction` points at. */
    public function forceDelete(Request $request): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);
        $record = $manager::resolveRecord($parent, $this->childKey($request));

        $this->refuseUnlessTrashed($record, 'force deleted');

        $manager::authorizeMutation($parent, 'forceDelete', $record);
        $this->refuseUndrawn($manager, $resource, $parent, $record, 'forceDelete', $request);

        $action = $this->drawnAction($manager, $resource, $parent, 'forceDelete', $request, $record);

        $deleted = false;

        if (! ActionLifecycle::run($action, $record->getConnection(), static function () use ($record, &$deleted): void {
            $deleted = (bool) $record->forceDelete();
        }, named: ['record' => $record])) {
            return back();
        }

        $url = ActionLifecycle::ended($action, $deleted, ['record' => $record], $manager::sendForceDeletedNotification(...));

        return $this->endedAt($url, $deleted, $manager, $resource, $parent);
    }

    /**
     * Restores the selection. The keys resolve against the manager's own table, so the trashed
     * filter's state has to ride the request for a trashed row to be reachable, as it does for any
     * bulk action over trashed rows; the rows are then fetched through the parent's relation.
     */
    public function bulkRestore(Request $request): RedirectResponse
    {
        return $this->bulkSoftDelete($request, 'restoreAny', 'restored', static fn (Model $record): bool => SoftDeleteState::isTrashed($record) && SoftDeleteState::restore($record));
    }

    public function bulkForceDelete(Request $request): RedirectResponse
    {
        return $this->bulkSoftDelete($request, 'forceDeleteAny', 'force deleted', static fn (Model $record): bool => SoftDeleteState::isTrashed($record) && $record->forceDelete() === true);
    }

    /** @param  Closure(Model): bool  $operation */
    private function bulkSoftDelete(Request $request, string $ability, string $verb, Closure $operation): RedirectResponse
    {
        [$manager, $resource] = $this->context($request);

        $parent = $this->writableParent($manager, $resource, $request);

        $manager::authorizeMutation($parent, $ability);

        $relation = $manager::getRelationship($parent);

        if (! SoftDeleteState::usesSoftDeletes($relation->getRelated())) {
            throw $this->notSoftDeleting($relation->getRelated(), $verb);
        }
        $this->refuseDuplicateKeys($manager, $relation, 'bulk '.($ability === 'restoreAny' ? 'restore' : 'force delete'));
        $this->refuseUnauthorized($manager, $resource, $parent, $ability === 'restoreAny' ? 'bulkRestore' : 'bulkForceDelete', $request);

        $table = $manager::getTable($parent);
        $keys = $this->selectedKeys($request, $table);

        $resolved = $keys === [] ? new EloquentCollection : $manager::resolveRecords($parent, $keys);
        $records = $resolved->keyBy->getKey()->all();
        $report = BulkProcessingReport::for(count($keys));

        $completed = ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, $ability === 'restoreAny' ? 'bulkRestore' : 'bulkForceDelete', $request), $relation->getRelated()->getConnection(), static function () use ($keys, $records, $operation, $report): void {
            foreach ($keys as $key) {
                $record = $records[(string) $key] ?? null;

                if ($record === null || ! $operation($record)) {
                    $report->reportFailure();
                }
            }
        }, named: ['records' => $resolved]);

        if (! $completed) {
            return back();
        }

        $table->reconcileSelection($request);
        $report->notify();

        return $manager::redirectAfterMutation($resource, $parent);
    }

    /**
     * Under duplicates a row key is a pivot key, so a write that resolves related models by it
     * would act on the wrong records. Refused loudly: a bulk write should not guess at what the
     * reader selected.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  HasMany<Model, Model>|MorphMany<Model, Model>|BelongsToMany<Model, Model>|HasOneOrManyThrough<Model, Model, Model, mixed>  $relation
     */
    private function refuseDuplicateKeys(string $manager, HasMany|MorphMany|BelongsToMany|HasOneOrManyThrough $relation, string $operation): void
    {
        if (! $relation instanceof BelongsToMany || ! $manager::allowsDuplicates()) {
            return;
        }

        throw new RuntimeException(sprintf(
            '%s allows duplicates, so its row keys are pivot keys rather than %s keys: a %s cannot resolve them. Use the bulk detach route instead.',
            $manager,
            class_basename($relation->getRelated()),
            $operation,
        ));
    }

    /** A live child is answered as a key that does not resolve, so the two cannot be told apart. */
    private function refuseUnlessTrashed(Model $record, string $verb): void
    {
        if (! SoftDeleteState::usesSoftDeletes($record)) {
            throw $this->notSoftDeleting($record, $verb);
        }

        abort_unless(SoftDeleteState::isTrashed($record), 404);
    }

    private function notSoftDeleting(Model $record, string $verb): RuntimeException
    {
        return new RuntimeException(sprintf('%s cannot be %s: it does not use the SoftDeletes trait.', $record::class, $verb));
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
     * The selection envelope, resolved by the manager's own table so the bulk routes answer as a
     * core table's do: a claimed key survives only when the table's scoped query reaches it and
     * its selectability allows it, and `mode=all` starts from the server's filtered query and
     * subtracts the client's exclude list, which can only shrink the set.
     *
     * @return list<string>
     */
    private function selectedKeys(Request $request, Table $table): array
    {
        foreach (['records', 'deselected'] as $list) {
            $claimed = $request->input($list);

            abort_if(is_array($claimed) && count($claimed) > Table::MAX_CLAIMED_KEYS, 413);
        }

        $request->validate([
            'mode' => ['required', 'in:explicit,all'],
            'records' => ['array', 'required_if:mode,explicit', 'prohibited_if:mode,all'],
            'records.*' => ['string'],
            'deselected' => ['array'],
            'deselected.*' => ['string'],
        ]);

        return $table->selectedKeys($request);
    }

    /**
     * The picker's submitted keys. One field name serves the single and the multiple picker, as in
     * v5 (`$data['recordId']`, the write branching on `is_array`). Non-scalars are dropped here and
     * unknown keys by the write, so neither reaches Eloquent.
     *
     * @return list<int|string>
     */
    private function recordKeys(Request $request): array
    {
        $raw = $request->input('recordId');

        $values = is_array($raw) ? $raw : [$raw];

        abort_if(count($values) > Table::MAX_CLAIMED_KEYS, 413);

        return array_values(array_map(
            static fn (mixed $key): int|string => is_int($key) ? $key : (string) $key,
            array_filter($values, static fn (mixed $key): bool => is_int($key) || is_string($key)),
        ));
    }

    /**
     * The parent a read answers for. A reader the policy refuses `viewAny` gets the 404 a missing
     * parent gets, so a refusal confirms nothing.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function readableParent(string $manager, string $resource, Request $request): Model
    {
        $parent = $manager::resolveParent($resource, $request);

        abort_unless($manager::canViewAny($parent), 404);

        return $parent;
    }

    /**
     * The parent a write acts under. A manager no page that allows `canAccess()` hosts for writes
     * refuses first, before the parent resolves; a read only manager refuses once it does. The owner's `update` is asked next, as an owner edit asks it, since a manager is reached from
     * the owner's edit page: a nested owner's parent `update` first, then the owner's, each through
     * its resource's own hook.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function writableParent(string $manager, string $resource, Request $request): Model
    {
        // Before the parent is looked up: a refusal that depends on no row confirms nothing about one.
        abort_unless($manager::isWritableOn($resource), 403);

        $parent = $manager::resolveParent($resource, $request);

        abort_if($manager::isReadOnly(), 403);

        $resource::authorizeWrite('update', $parent);

        return $parent;
    }

    /**
     * The keys a detach or dissociate may write, after the policy has answered for the child. A key
     * the relation does not hold, or holds only behind a global scope, is not a row to authorize:
     * it writes nothing and the request answers as it always did, so a reader learns nothing about
     * a row of another parent and no write reaches a row the policy was never asked about.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     * @return list<string>
     */
    private function memberKeys(string $manager, string $resource, Model $parent, string $ability, Request $request): array
    {
        $key = $this->childKey($request);

        try {
            $record = $manager::resolveRecord($parent, $key);
        } catch (ModelNotFoundException) {
            return [];
        }

        $manager::authorizeMutation($parent, $ability, $record);
        $this->refuseUndrawn($manager, $resource, $parent, $record, $ability, $request);

        return [$key];
    }

    /**
     * A forged write to a row whose action the table draws hidden or disabled for it is refused, as
     * v5's mountAction() refuses such an action; the policy alone answered before (ADR-0162).
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function refuseUndrawn(string $manager, string $resource, Model $parent, Model $record, string $route, Request $request): void
    {
        abort_if($manager::getTable($parent)->refusesRowWrite($manager::getUrl($resource, $route, $parent), $request->method(), $record), 403);
    }

    /**
     * A forged header or bulk write whose action authorize() refuses answers 403, as a row's does
     * through refuseUndrawn() (decision D10). A picker's GET names the write it feeds by `$method`.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function refuseUnauthorized(string $manager, string $resource, Model $parent, string $route, Request $request, ?string $method = null): void
    {
        abort_if($manager::getTable($parent)->refusesUnauthorizedWrite($manager::getUrl($resource, $route, $parent), $method ?? $request->method()), 403);
    }

    /**
     * The action the manager's table draws for this route, whose lifecycle hooks the write runs.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function drawnAction(string $manager, string $resource, Model $parent, string $route, Request $request, ?Model $record = null): ?Action
    {
        return $manager::getTable($parent)->drawnActionFor($manager::getUrl($resource, $route, $parent), $request->method(), $record);
    }

    /**
     * Where a record write lands: the action's own url, else back to the page for a write that did
     * not take effect, else the manager's own redirect.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     */
    private function endedAt(?string $url, bool $succeeded, string $manager, string $resource, Model $parent): RedirectResponse
    {
        return match (true) {
            $url !== null => redirect()->to($url),
            $succeeded => $manager::redirectAfterMutation($resource, $parent),
            default => back(),
        };
    }

    /**
     * A detach or dissociate of one row through the lifecycle of the action drawn for it, ended as
     * v5 ends it: the action's own success notification and redirect, else the fixed ones.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     * @param  list<string>  $keys  what memberKeys() resolved: none for a row that is gone
     * @param  Closure(): mixed  $write
     * @param  Closure(): mixed  $fixedNotification
     */
    private function linkWrite(string $manager, string $resource, Model $parent, string $route, Request $request, array $keys, Closure $write, Closure $fixedNotification): RedirectResponse
    {
        $record = $keys === [] ? null : $manager::resolveRecord($parent, $keys[0]);
        $action = $record === null ? null : $this->drawnAction($manager, $resource, $parent, $route, $request, $record);
        $named = $record === null ? [] : ['record' => $record];

        if (! ActionLifecycle::run($action, $manager::getRelationship($parent)->getRelated()->getConnection(), $write, named: $named)) {
            return back();
        }

        return $this->endedAt(ActionLifecycle::ended($action, true, $named, $fixedNotification), true, $manager, $resource, $parent);
    }

    /**
     * A bulk detach or dissociate through the lifecycle of the bulk action drawn for it.
     *
     * @param  class-string<RelationManager>  $manager
     * @param  class-string<resource>  $resource
     * @param  list<string>  $keys
     */
    private function runBulkLinkWrite(string $manager, string $resource, Model $parent, string $route, Request $request, array $keys, Closure $write): bool
    {
        return ActionLifecycle::run($this->drawnAction($manager, $resource, $parent, $route, $request), $manager::getRelationship($parent)->getRelated()->getConnection(), $write, named: ['records' => $keys === [] ? new EloquentCollection : $manager::resolveRecords($parent, $keys)]);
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
