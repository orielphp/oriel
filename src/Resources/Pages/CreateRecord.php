<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Oriel\Oriel\Http\Precognition;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Page;
use Oriel\Oriel\Resources\Resource;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Enums\Operation;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The resource create page and its store handler. The form arrives pre-configured (store action,
 * "Create" submit label, which a submitLabel() call in form() overrides). store() resolves the
 * app's $storeRequest through the container, which runs authorization and validation as
 * controller-method injection does, so a failure takes Laravel's ordinary redirect back with the
 * error bag. The Resource's hooks run around the validated data; success flashes the "Created"
 * notification and redirects as v5 does: to the new record's view page when the reader may view it,
 * else its edit page when they may update it, else the list. Override getRedirectUrl() on a
 * subclassed page to change that.
 */
class CreateRecord extends Page
{
    use InteractsWithHeader;
    use InteractsWithResource;

    protected static bool $canCreateAnother = true;

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        $form = $resource::authorForm(
            Form::make($resource::routeUrl('store'))
                ->operation(Operation::Create)
                ->submitLabel($this->chrome('resources.create_submit'))
                ->createAnotherLabel($this->canCreateAnother() ? $this->chrome('resources.create_another') : null)
                ->cancelUrl($resource::routeUrl('index')),
        );

        $resource::prepareForm($form);

        return $this->withHeader([$form]);
    }

    /** v5's `create`, through the hook the store route asks. */
    #[\Override]
    protected function authorizeAccess(): void
    {
        $this->resource($this->request())::authorizeMutation('create');
    }

    public function store(Request $request): SymfonyResponse
    {
        $resource = $this->resource($request);

        $resource::authorizeWrite('create');

        Form::shareRequestContext($request, Operation::Create, null);

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): mixed => app($resource::getStoreRequest()));
        }

        /** @var FormRequest $formRequest */
        $formRequest = app($resource::getStoreRequest());

        /** @var array<string, mixed> $data */
        $data = $formRequest->validated();

        // A container bound to a relation is saved after the record, through the relation, and its
        // state is not the record's own, as in v5. The declaration the page
        // rendered decides.
        $form = $resource::authorForm(Form::make($resource::routeUrl('store'))->operation(Operation::Create))->model($resource::getModel());

        // A forged repeater claim is refused before any hook runs; the transaction rolls back a
        // later refusal.
        $form->validateRelationshipClaims(null, $data);

        $record = new ($resource::getModel())()->getConnection()->transaction(static function () use ($resource, $form, $data): Model {
            $record = $resource::handleRecordCreation($resource::mutateFormDataBeforeCreate($form->withoutRelationships($data)));

            $form->saveRelationships($record, $data);

            return $record;
        });

        Notification::make()
            ->title($this->chrome('resources.created'))
            ->success()
            ->send();

        // v5's createAnother(): the record is saved and the reader starts the next one.
        if ($request->boolean(Form::ANOTHER_KEY) && $this->canCreateAnother()) {
            return redirect()->to($resource::routeUrl('create'));
        }

        return redirect()->to($this->getRedirectUrl($resource, $record));
    }

    /** v5's name: whether the page draws "Create & create another". */
    public function canCreateAnother(): bool
    {
        return static::$canCreateAnother;
    }

    /** v5's name: turns "Create & create another" off for this page class. */
    public static function disableCreateAnother(): void
    {
        static::$canCreateAnother = false;
    }

    #[\Override]
    public function getTitle(): string
    {
        return static::$title ?? $this->chrome('resources.create_title', [
            'label' => $this->resource($this->request())::getTitleCaseModelLabel(),
        ]);
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getRedirectUrl(string $resource, Model $record): string
    {
        return $resource::getRecordPageUrl($record) ?? $resource::getUrl('index');
    }
}
