<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\ActionLifecycle;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\SoftDeleteState;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The resource edit page and its update and destroy handlers. The record resolves from the raw
 * {record} route parameter through the resource's resolveRecord() (findOrFail, so a missing record
 * 404s like implicit binding). The authored form() arrives pre-configured with the update action,
 * the put method and a "Save changes" submit label, then fill() maps the record's
 * attributesToArray() (through mutateFormDataBeforeFill) onto the fields by name. update() mirrors
 * store() with the save-side hooks, flashes "Saved" and redirects as v5 does: back to the edit page
 * while the reader may still update the record, else its view page, else the list. destroy()
 * deletes and redirects to the list with "Deleted".
 */
class EditRecord extends Page
{
    use InteractsWithHeader;
    use InteractsWithRecord;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        $resource = $this->resource($this->request());
        $record = $this->getRecord();

        $form = $resource::authorForm(
            Form::make($resource::routeUrl('update', ['record' => $record]))
                ->operation(Operation::Edit)
                ->record($record)
                ->method('put')
                ->submitLabel($this->chrome('resources.save_submit'))
                ->cancelUrl($resource::routeUrl('index')),
        );

        $form->fill($resource::mutateFormDataBeforeFill($record->attributesToArray()));
        $form->model($resource::getModel())->fillRelationships($record);

        // Model context and async option URLs, after fill so the filled value takes part in
        // resolving the edit value.
        $resource::prepareForm($form);

        return $this->withHeader([$form]);
    }

    #[\Override]
    protected static ?string $navigationIcon = 'square-pen';

    #[\Override]
    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? self::chrome('resources.edit');
    }

    /** As v5's, for a reader who may update the record. */
    #[\Override]
    public static function getSubNavigationUrl(array $parameters = []): ?string
    {
        return static::recordPageUrl($parameters, static fn (string $resource, Model $record): bool => $resource::canWrite('update', $record));
    }

    /** v5's `update` on the record, through the hook the update route asks. */
    #[\Override]
    protected function authorizeAccess(): void
    {
        $this->resource($this->request())::authorizeMutation('update', $this->getRecord());
    }

    public function update(Request $request): SymfonyResponse
    {
        $resource = $this->resource($request);
        $record = $this->resolveRouteRecord($resource, $request);

        $resource::authorizeWrite('update', $record);

        Form::shareRequestContext($request, Operation::Edit, $record);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): mixed => app($resource::getUpdateRequest()));
        }

        /** @var FormRequest $formRequest */
        $formRequest = app($resource::getUpdateRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        // A container bound to a relation is saved after the record, through the relation, and its
        // state is not the record's own, as in v5. The declaration the page
        // rendered decides.
        $form = $resource::authorForm(Form::make($resource::routeUrl('update', ['record' => $record]))->operation(Operation::Edit)->record($record))->model($resource::getModel());

        // A forged repeater claim is refused before any hook runs; the transaction rolls back a
        // later refusal.
        $form->validateRelationshipClaims($record, $data);

        $record = $record->getConnection()->transaction(static function () use ($resource, $form, $record, $data): Model {
            $record = $resource::handleRecordUpdate($record, $resource::mutateFormDataBeforeSave($form->withoutRelationships($data)));

            $form->saveRelationships($record, $data);

            return $record;
        });

        Notification::make()
            ->title($this->chrome('resources.saved'))
            ->success()
            ->send();

        return redirect()->to($this->getRedirectUrl($resource, $record));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);

        $record = $this->resolveRouteRecord($resource, $request);

        $resource::authorizeWrite('delete', $record);
        $this->refuseUndrawn($resource, $record, 'destroy', $request);

        if (! ActionLifecycle::run($this->drawnAction($resource, $record, 'destroy', $request), $record->getConnection(), static fn (): ?bool => $record->delete(), named: ['record' => $record])) {
            return back();
        }

        Notification::make()
            ->title($this->chrome('resources.deleted'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    /**
     * Restores one trashed record, the endpoint `RestoreAction` points at.
     *
     * This and `forceDestroy()` resolve their record through the same `record()` helper as
     * `destroy()`, so both honour the resource's `recordRouteBindingQuery()`: a resource that has
     * not opted into resolving trashed records 404s here, and the 404 points at the one override
     * that turns the family on.
     *
     * The refusal is loud rather than a silent no-op, because `restore()` on a model without the
     * trait is a fatal deep in Eloquent, and on a live record a no-op that would still flash
     * success.
     */
    public function restore(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->resolveRouteRecord($resource, $request);

        if (! SoftDeleteState::usesSoftDeletes($record)) {
            throw new RuntimeException(sprintf('%s cannot be restored: it does not use the SoftDeletes trait.', $record::class));
        }

        abort_unless(SoftDeleteState::isTrashed($record), 404);

        $resource::authorizeWrite('restore', $record);
        $this->refuseUndrawn($resource, $record, 'restore', $request);

        if (! ActionLifecycle::run($this->drawnAction($resource, $record, 'restore', $request), $record->getConnection(), static fn (): bool => SoftDeleteState::restore($record), named: ['record' => $record])) {
            return back();
        }

        Notification::make()
            ->title($this->chrome('resources.restored'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    /**
     * Permanently removes one record, the endpoint `ForceDeleteAction` points at. See `restore()`
     * for why it resolves through the same seam and why the guard is loud.
     */
    public function forceDestroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->resolveRouteRecord($resource, $request);

        if (! SoftDeleteState::usesSoftDeletes($record)) {
            throw new RuntimeException(sprintf('%s cannot be force deleted: it does not use the SoftDeletes trait.', $record::class));
        }

        abort_unless(SoftDeleteState::isTrashed($record), 404);

        $resource::authorizeWrite('forceDelete', $record);
        $this->refuseUndrawn($resource, $record, 'forceDelete', $request);

        if (! ActionLifecycle::run($this->drawnAction($resource, $record, 'forceDelete', $request), $record->getConnection(), static fn (): ?bool => $record->forceDelete(), named: ['record' => $record])) {
            return back();
        }

        Notification::make()
            ->title($this->chrome('resources.force_deleted'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    /**
     * A forged write to a record whose action is drawn hidden or disabled for it is refused, as the
     * manager routes are (ADR-0162): these routes serve the list table's row actions and the record
     * pages' header actions, so the write passes when any action targeting it, in either, draws.
     *
     * @param  class-string<resource>  $resource
     */
    private function refuseUndrawn(string $resource, Model $record, string $route, Request $request): void
    {
        abort_if($resource::getTable()->refusesRowWrite([$resource::rowRouteUrl($route), $resource::routeUrl($route, ['record' => $record])], $request->method(), $record, $this->recordHeaderActions($resource, $request)), 403);
    }

    /**
     * The row or header action that draws for this write, whose lifecycle hooks it runs.
     *
     * @param  class-string<resource>  $resource
     */
    private function drawnAction(string $resource, Model $record, string $route, Request $request): ?Action
    {
        return $resource::getTable()->drawnActionFor([$resource::rowRouteUrl($route), $resource::routeUrl($route, ['record' => $record])], $request->method(), $record, $this->recordHeaderActions($resource, $request));
    }

    /**
     * @param  class-string<resource>  $resource
     * @return array<Component>
     */
    private function recordHeaderActions(string $resource, Request $request): array
    {
        $headerActions = [];

        foreach (array_intersect_key($resource::getPages(), ['edit' => true, 'view' => true]) as $class) {
            $page = app($class);

            if ($page instanceof self || $page instanceof ViewRecord) {
                array_push($headerActions, ...$page->headerActionsFor($request));
            }
        }

        return $headerActions;
    }

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.edit_title', [
            'label' => $this->getRecordTitle(),
        ]);
    }

    /**
     * Asked after the save, so a save that takes away the reader's update leaves the edit page.
     *
     * @param  class-string<resource>  $resource
     */
    protected function getRedirectUrl(string $resource, Model $record): string
    {
        return $resource::canWrite('update', $record)
            ? $resource::getUrl('edit', ['record' => $record])
            : $resource::getRecordPageUrl($record) ?? $resource::getUrl('index');
    }
}
