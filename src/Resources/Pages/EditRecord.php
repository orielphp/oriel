<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Heading;
use RuntimeException;

/**
 * ADR-0029 R2 to R4: the resource edit page and its update and destroy
 * handlers. The record resolves from the raw {record} route parameter
 * through the resource's resolveRecord() (findOrFail, so a missing record
 * 404s exactly like implicit binding). The same authored form() serves this
 * page: it arrives pre-configured with the update action, the put method,
 * and the "Save changes" submit-label default, then fill() maps the
 * record's attributesToArray() (through mutateFormDataBeforeFill) onto the
 * field defaults by name, compound-aware per ADR-0027. update() mirrors
 * store() with the save-side hooks; success flashes "Saved" and redirects
 * to the index (Filament's edit chain with View removed). destroy() deletes,
 * flashes "Deleted", and redirects to the index.
 */
class EditRecord extends Page
{
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());
        $record = $this->record($resource, $this->request());

        $form = $resource::form(
            Form::make(route($resource::getSlug().'.update', ['record' => $record], absolute: false))
                ->method('put')
                ->submitLabel($this->chrome('resources.save_submit')),
        );

        $form->fill($resource::mutateFormDataBeforeFill($record->attributesToArray()));

        // Model context and async option URLs (ADR-0031 D6, D2), after fill so
        // the filled value participates in the edit-value resolution.
        $resource::prepareForm($form);

        return [
            Heading::make($this->getTitle())->level(1),
            $form,
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->record($resource, $request);

        /** @var FormRequest $formRequest */
        $formRequest = app($resource::getUpdateRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        $resource::handleRecordUpdate($record, $resource::mutateFormDataBeforeSave($data));

        Notification::make()
            ->title($this->chrome('resources.saved'))
            ->success()
            ->send();

        return redirect()->to($this->getRedirectUrl($resource));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);

        $this->record($resource, $request)->delete();

        Notification::make()
            ->title($this->chrome('resources.deleted'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    /**
     * Un-delete one trashed record (ADR-0080), the endpoint `RestoreAction`
     * points at.
     *
     * Both this and `forceDestroy()` below reach their record through the same
     * `record()` helper `destroy()` uses, so both inherit the resource's
     * `recordRouteBindingQuery()` — which means a resource that has NOT opted
     * into resolving trashed records 404s here rather than half-working. That
     * is the correct failure: restoring a record you cannot open is not a
     * capability worth having, and the 404 points at the one override that
     * turns the whole family on.
     *
     * The refusal is loud rather than a silent no-op, because `restore()` on a
     * model without the trait is a fatal deep in Eloquent and on a live record
     * is a no-op that would still flash success.
     */
    public function restore(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->record($resource, $request);

        if (! method_exists($record, 'restore')) {
            throw new RuntimeException(sprintf('%s cannot be restored: it does not use the SoftDeletes trait.', $record::class));
        }

        $record->restore();

        Notification::make()
            ->title($this->chrome('resources.restored'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    /**
     * Permanently remove one record (ADR-0080), the endpoint
     * `ForceDeleteAction` points at. See `restore()` above for why it resolves
     * through the same seam and why the guard is loud.
     */
    public function forceDestroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);
        $record = $this->record($resource, $request);

        if (! method_exists($record, 'trashed')) { // the SoftDeletes marker: Model itself has forceDelete()
            throw new RuntimeException(sprintf('%s cannot be force deleted: it does not use the SoftDeletes trait.', $record::class));
        }

        $record->forceDelete();

        Notification::make()
            ->title($this->chrome('resources.force_deleted'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.edit_title', [
            'label' => $this->resource($this->request())::getModelLabel(),
        ]);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getRedirectUrl(string $resource): string
    {
        return $resource::getUrl('index');
    }

    /**
     * @param  class-string<resource>  $resource
     */
    private function record(string $resource, Request $request): Model
    {
        // A URL segment is always a string; nothing else binds {record}
        // because the base Page __invoke consumes no route parameters.
        $key = $request->route('record');

        if (! is_string($key)) {
            throw new RuntimeException(sprintf(
                '%s expects a {record} route parameter; register the route through YourResource::routes().',
                static::class,
            ));
        }

        return $resource::resolveRecord($key);
    }
}
