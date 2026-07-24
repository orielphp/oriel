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
                ->submitLabel((string) trans('oriel::resources.save_submit')),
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
            ->title((string) trans('oriel::resources.saved'))
            ->success()
            ->send();

        return redirect()->to($this->getRedirectUrl($resource));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);

        $this->record($resource, $request)->delete();

        Notification::make()
            ->title((string) trans('oriel::resources.deleted'))
            ->success()
            ->send();

        return redirect()->to($resource::getUrl('index'));
    }

    public function getTitle(): string
    {
        return static::$title ?? (string) trans('oriel::resources.edit_title', [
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
