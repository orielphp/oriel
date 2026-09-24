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

/**
 * ADR-0029 R3: the resource create page and its store handler. The form the
 * author receives is pre-configured (store action, "Create" submit-label
 * default; a submitLabel() call in form() overrides it). store() validates
 * by resolving the app's $storeRequest through the container, which runs
 * authorization and validation exactly as controller-method injection does,
 * so a failure takes Laravel's ordinary redirect-back-with-the-error-bag
 * path. Around the validated data run the v5-named hooks on the Resource;
 * success flashes the v5 "Created" notification and redirects to the new
 * record's edit page (Filament's create chain with View removed), the
 * override point being getRedirectUrl() on a subclassed page.
 */
class CreateRecord extends Page
{
    use InteractsWithHeader;
    use InteractsWithResource;

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $form = $resource::form(
            Form::make(route($resource::getSlug().'.store', absolute: false))
                ->submitLabel($this->chrome('resources.create_submit')),
        );

        // Model context and async option URLs (ADR-0031 D6, D2).
        $resource::prepareForm($form);

        return $this->withHeader([$form]);
    }

    public function store(Request $request): RedirectResponse
    {
        $resource = $this->resource($request);

        /** @var FormRequest $formRequest */
        $formRequest = app($resource::getStoreRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        // A container bound to a relation (ADR-0104) is saved after the record,
        // through the relation, and its state is not the record's own, as v5's
        // create page does it. The same declaration the page rendered decides.
        $form = $resource::form(Form::make(route($resource::getSlug().'.store', absolute: false)));

        $record = $resource::handleRecordCreation($resource::mutateFormDataBeforeCreate($form->withoutRelationships($data)));

        $form->saveRelationships($record, $data);

        Notification::make()
            ->title($this->chrome('resources.created'))
            ->success()
            ->send();

        return redirect()->to($this->getRedirectUrl($resource, $record));
    }

    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.create_title', [
            'label' => $this->resource($this->request())::getModelLabel(),
        ]);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getRedirectUrl(string $resource, Model $record): string
    {
        return $resource::getUrl('edit', ['record' => $record]);
    }
}
