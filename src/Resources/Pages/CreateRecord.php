<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Oriel\Oriel\Actions\ActionLifecycle;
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
 * error bag. v5's lifecycle hooks the page declares (beforeFill, afterFill, beforeValidate,
 * afterValidate, beforeCreate, afterCreate) run in v5's order around the page's mutator and handler,
 * which default to the Resource's; halt() in a hook stops the rest. Success sends
 * getCreatedNotification() and redirects as v5 does: to the new record's view page when the reader may view it,
 * else its edit page when they may update it, else the list. Override getRedirectUrl() on a
 * subclassed page to change that.
 */
class CreateRecord extends Page
{
    use CanCallHooks;
    use InteractsWithHeader;
    use InteractsWithResource;

    protected static bool $canCreateAnother = true;

    /** v5's: the record handleRecordCreation() returned, for afterCreate() and later to read. */
    public ?Model $record = null;

    /**
     * @return array<Component>
     */
    #[\Override]
    protected function content(): array
    {
        $resource = $this->resource($this->request());

        // v5 fills once, on mount, never on a re-evaluation.
        $fills = $this->isPageVisit() && $this->fillStep(fn () => $this->callHook('beforeFill'));

        $form = $resource::authorForm(
            Form::make($resource::routeUrl('store'))
                ->operation(Operation::Create)
                ->submitLabel($this->chrome('resources.create_submit'))
                ->createAnotherLabel($this->canCreateAnother() ? $this->chrome('resources.create_another') : null)
                ->cancelUrl($resource::routeUrl('index')),
        );

        $resource::prepareForm($form);

        if ($fills) {
            $this->fillStep(fn () => $this->callHook('afterFill'));
        }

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

        Form::shareRequestContext($request, Operation::Create, null, $resource::getModel());

        if ($request->isAttemptingPrecognition()) {
            return Precognition::answer($request, static fn (): mixed => app($resource::getStoreRequest()));
        }

        // A container bound to a relation is saved after the record, through the relation, and its
        // state is not the record's own, as in v5. The declaration the page rendered decides.
        $form = $resource::authorForm(Form::make($resource::routeUrl('store'))->operation(Operation::Create))->model($resource::getModel());
        $this->record = null;

        // v5's create(): the hooks, the mutator and the handler in one transaction, a halt keeping
        // what ran unless it rolls back.
        $completed = ActionLifecycle::run(null, new ($resource::getModel())()->getConnection(), function (array $named) use ($form): void {
            /** @var array<string, mixed> $validated */
            $validated = $named['data'];
            $data = $this->mutateFormDataBeforeCreate($form->withoutRelationships($validated));
            $this->callHook('beforeCreate');
            $this->record = $this->handleRecordCreation($data);
            $form->saveRelationships($this->record, $validated);
            $this->callHook('afterCreate');
        }, function () use ($resource, $form): array {
            $this->callHook('beforeValidate');

            /** @var FormRequest $formRequest */
            $formRequest = app($resource::getStoreRequest());

            /** @var array<string, mixed> $data */
            $data = $formRequest->validated();

            // A forged repeater claim is refused before the write; the transaction rolls it back.
            $form->validateRelationshipClaims(null, $data);
            $this->callHook('afterValidate');

            return $data;
        });

        $record = $this->record;

        if (! $completed || ! $record instanceof Model) {
            return back();
        }

        $this->getCreatedNotification()?->send();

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
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->resource(request())::mutateFormDataBeforeCreate($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->resource(request())::handleRecordCreation($data);
    }

    /** v5's: none when the title is blank. */
    protected function getCreatedNotification(): ?Notification
    {
        $title = $this->getCreatedNotificationTitle();

        return $title === null || $title === '' ? null : Notification::make()->success()->title($title);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->chrome('resources.created');
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getRedirectUrl(string $resource, Model $record): string
    {
        return $resource::getRecordPageUrl($record) ?? $resource::getUrl('index');
    }
}
