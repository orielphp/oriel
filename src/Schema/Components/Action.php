<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use BackedEnum;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Actions\ActionStatus;
use Oriel\Oriel\Actions\SealedArguments;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Resources\RelationManagers\RelationManager;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Concerns\CanBeAuthorized;
use Oriel\Oriel\Schema\Concerns\CanBeMounted;
use Oriel\Oriel\Schema\Concerns\CanDeselectRecordsAfterCompletion;
use Oriel\Oriel\Schema\Concerns\CanNotify;
use Oriel\Oriel\Schema\Concerns\CanOpenModal;
use Oriel\Oriel\Schema\Concerns\CanRedirect;
use Oriel\Oriel\Schema\Concerns\CanReevaluateModal;
use Oriel\Oriel\Schema\Concerns\FindsSelectFields;
use Oriel\Oriel\Schema\Concerns\HasArguments;
use Oriel\Oriel\Schema\Concerns\HasGroupedIcon;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\HasLifecycleHooks;
use Oriel\Oriel\Schema\Concerns\HasParentActions;
use Oriel\Oriel\Schema\Concerns\HasTableIcon;
use Oriel\Oriel\Schema\Concerns\HasTriggerChrome;
use Oriel\Oriel\Schema\Concerns\HasWizard;
use Oriel\Oriel\Schema\Concerns\InteractsWithSelectedRecords;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\KeyBinding;
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use Oriel\Oriel\Schema\Support\StatePath;
use Oriel\Oriel\Support\Exceptions\Cancel;
use Oriel\Oriel\Support\Exceptions\Halt;
use Oriel\Oriel\Support\RequestMemo;
use ReflectionFunction;
use ReflectionParameter;
use Throwable;
use UnitEnum;

/**
 * Navigates with url() or posts with action(). A confirmation or a schema() form opens a modal;
 * both ride the "modal" prop, with "confirm" marking a confirmation.
 */
class Action extends Component
{
    use CanBeAuthorized;
    use CanBeMounted;
    use CanDeselectRecordsAfterCompletion;
    use CanNotify;
    use CanOpenModal;
    use CanRedirect;
    use CanReevaluateModal;
    use FindsSelectFields;
    use HasArguments;
    use HasGroupedIcon;
    use HasLabel;
    use HasLifecycleHooks;
    use HasParentActions;
    use HasTableIcon;
    use HasTriggerChrome;
    use HasWizard;
    use InteractsWithSelectedRecords;

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    private bool $methodDeclared = false;

    private bool $requiresConfirmation = false;

    /** A preset's own confirmation, which gives way to a schema() the author adds. */
    private bool $confirmationIsDefault = false;

    private bool $hasForm = false;

    /** v5's schema(Closure), asked when the modal's children are first needed. */
    private ?Closure $schemaUsing = null;

    private ?RequestMemo $rowVisibility = null;

    /** @var array{0: Model|array<string, mixed>|null, 1: array<string, mixed>}|null The record and arguments the closure was last asked with. */
    private ?array $schemaAskedWith = null;

    /** @var bool|string|array<string, mixed>|Closure|null */
    private bool|string|array|Closure|null $prefill = null;

    /** An action() closure asking for `$get` or `$set`: it writes form state on click. */
    private ?Closure $writesState = null;

    /** v5's `postToUrl()`: the url() is posted to, drawn as the route form's `action`. */
    private bool $postsToUrl = false;

    /** v5's action() closure, run by the page's call route (ADR-0170). */
    private ?Closure $callback = null;

    /** A preset's own closure: drawn without a url where no page routes it, as before it had one. */
    private bool $callbackIsDefault = false;

    private ?ActionStatus $status = null;

    private bool|string|UnitEnum|Closure|null $authorizeIndividualRecords = null;

    /** The page's `getDefaultActionIndividualRecordAuthorizationResponseResolver()`, bound with the page's default authorization. */
    private ?Closure $defaultIndividualRecordAuthorization = null;

    /** @var list<string> the refusals' messages, one per distinct message, as v5 gathers them */
    private array $bulkAuthorizationFailureMessages = [];

    private int $bulkAuthorizationFailureWithoutMessageCount = 0;

    private string|Closure|null $missingBulkAuthorizationFailureNotificationMessage = null;

    private int $bulkProcessingFailureWithoutMessageCount = 0;

    private string|Closure|null $missingBulkProcessingFailureNotificationMessage = null;

    private int|Closure|null $rateLimit = null;

    /** v5's `using()` (`CanCustomizeProcess`): replaces a preset's own work. */
    private ?Closure $using = null;

    private ?int $totalSelectedRecordsCount = null;

    private int $successfulSelectedRecordsCount = 0;

    /** Set by fillForm(): the prefill must resolve to data, never to a url. */
    private bool $prefillIsData = false;

    private bool|Closure $keepOpen = false;

    private ?string $variant = null;

    /** A treatment, not a variant value: it combines with button(). */
    private bool|Closure $outlined = false;

    /** @var list<string> */
    private array $keyBindings = [];

    private string|int|float|Closure|null $badge = null;

    private string|Closure|null $badgeColor = null;

    private ?PlaceholderScope $placeholderScope = null;

    /**
     * The lineage inside a row's modal, taken as the row action registers, before any page binds a
     * row: whether an opener's modal draws this action, the record the nearest opener holding its
     * own lends in place of the row, and whether anything above it is asked its visibility against
     * the row, so its round trips must name the row to ask it again.
     */
    private bool $drawnInModal = false;

    /** @var Model|array<string, mixed>|null */
    private Model|array|null $openerRecord = null;

    private ?self $opener = null;

    private bool|Closure $pathAsksRecord = false;

    /** Whether something above this action's table is asked its visibility of the outer row. */
    private bool|Closure $asksOuterRow = false;

    /**
     * Whether this action's table is itself drawn in a row's modal, so no row further out can be
     * lent.
     */
    private bool $tableInRowModal = false;

    private ?string $routedCall = null;

    /** @var (Closure(Action): ?string)|null */
    private ?Closure $defaultRecordTitle = null;

    /** @var (Closure(Action): ?class-string<Model>)|null */
    private ?Closure $defaultModel = null;

    /** Set by the page as it answers this action's own round trip, its record resolved. */
    private bool $answering = false;

    private bool $drawnInNotification = false;

    /** The declared color, so a menu item draws a primary (given or resolved) where v5's gray default would not. */
    private string|Closure|null $declaredColor = null;

    /** @var Model|array<string, mixed>|null */
    private Model|array|null $record = null;

    /** @var class-string<Model>|Closure|null */
    private string|Closure|null $model = null;

    /** @var class-string<Model>|null the model of the table that draws this action, lent by the page */
    private ?string $tableModel = null;

    /** The table that draws this action, lent by the page for its record title; not a closure, which readsRecord() would count. */
    private ?Table $titleTable = null;

    private ?ActionGroup $group = null;

    /** The group whose menu draws this action, set by the group. */
    private ?ActionGroup $menu = null;

    /** The action whose modal form this one submits, set by makeModalSubmitAction(). */
    private ?self $submitsModalOf = null;

    /** Set by that action as it serializes, so a second submit drawn anywhere else is refused. */
    private bool $claimedBySubmitParent = false;

    /**
     * A record preset's confirmation heading, v5's "{verb} :label" with `getRecordTitle()`, else the
     * preset's own label while no record is known.
     */
    protected static function recordConfirmationHeading(string $key, string $fallback): Closure
    {
        return static fn (Action $action, mixed $record = null): string => $record instanceof Model
            ? self::chrome($key, ['label' => $action->getRecordTitle($record)])
            : self::chrome($fallback);
    }

    /**
     * v5's `getRecordTitle()` (`InteractsWithRecord.php:153-179`): the table's title for the record
     * (its `recordTitle()` or `recordTitleAttribute()`), else the model's label in words.
     */
    public function getRecordTitle(Model $record): string
    {
        return $this->titleTable?->getRecordTitle($record)
            ?? ($this->defaultRecordTitle === null ? null : ($this->defaultRecordTitle)($this))
            ?? Str::of(class_basename($record))->headline()->lower()->toString();
    }

    /**
     * Lends the page's answers for an action no table holds, v5's `getDefaultActionRecordTitle()`
     * and `getDefaultActionModel()`. Public because the caller is the Page.
     *
     * @internal
     *
     * @param  (Closure(Action): ?string)|null  $recordTitle
     * @param  (Closure(Action): ?class-string<Model>)|null  $model
     */
    public function pageDefaults(?Closure $recordTitle, ?Closure $model): static
    {
        $this->defaultRecordTitle = $recordTitle;
        $this->defaultModel = $model;

        return $this;
    }

    /**
     * Lends the table that draws this action, for its record title. Public because the caller is
     * the Page.
     *
     * @internal
     */
    public function titleTable(?Table $table): static
    {
        $this->titleTable = $table;

        return $this;
    }

    #[\Override]
    public static function make(?string $label = null): static
    {
        // static:: so a subclass's instantiate() override (a preset) is used.
        $action = static::instantiate();
        $action->confirmationIsDefault = $action->requiresConfirmation;
        $action->successNotificationIsDefault = true;

        if ($label !== null) {
            $action->label($label);
        }

        $action->configure();

        return $action;
    }

    /** Mutually exclusive with action() and, unless it posts with postToUrl(), with a modal form. */
    public function url(string|Closure $url): static
    {
        if ($this->postsToUrl) {
            return $this->postTo($url);
        }

        $this->guardExclusive('action');

        if ($this->callback !== null && ! $this->callbackIsDefault) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }

        // A url replaces a preset's own work, as v5's getUrl() takes the click before the action.
        $this->callback = null;
        $this->callbackIsDefault = false;

        if ($this->hasForm) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
        }

        $this->prop('url', $url);
        $this->refuseMethodBesideUrl();

        return $this;
    }

    public function openUrlInNewTab(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('urlInNewTab', $condition, false);
    }

    /**
     * v5's `postToUrl()`: the click posts to the url() with the reader's CSRF token instead of
     * navigating, so a confirmation or a modal form posts there as `action('/url')` does. The url
     * stays on this application's origin; a closure reading `$record` resolves per row.
     */
    public function postToUrl(bool $condition = true): static
    {
        if ($condition === $this->postsToUrl) {
            return $this;
        }

        $url = $this->propValue($condition ? 'url' : 'action');
        $this->forgetProp($condition ? 'url' : 'action');
        $this->postsToUrl = $condition;

        return is_string($url) || $url instanceof Closure ? $this->url($url) : $this;
    }

    private function postTo(string|Closure $url): static
    {
        $this->guardExclusive('url');

        if ($this->callback !== null) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }

        $this->refuseMethodBesideUrl();

        return $this->prop('action', $url);
    }

    /** @internal */
    public function postsToUrl(): bool
    {
        return $this->postsToUrl;
    }

    /**
     * Posts to this url; with schema(), the modal form submits here. A closure is v5's handler,
     * which the page runs on its call route (ADR-0170) with the form's posted state (ADR-0172),
     * unless it asks for `$set` (it writes form state, ADR-0159). A url to post to is
     * url()->postToUrl(). The later call
     * replaces the earlier, as v5's one handler does. Mutually exclusive with url().
     */
    public function action(string|Closure $url): static
    {
        $this->guardExclusive('url');
        $this->postsToUrl = false;
        $this->writesState = null;
        $this->callback = null;
        $this->callbackIsDefault = false;
        $this->forgetProp('action');

        // v5's action() closure that writes the form around it: run on the click's reactive pass,
        // never asked for a url.
        if ($url instanceof Closure && self::asksForSet($url)) {
            $this->writesState = $url;

            return $this;
        }

        if ($url instanceof Closure) {
            $this->callback = $url;

            return $this;
        }

        return $this->prop('action', $url);
    }

    /**
     * A record preset's own work, as v5's delete, force delete and restore do it: the write through
     * `process()`, a falsy answer a failure.
     *
     * @param  Closure(Model): mixed  $write
     */
    protected function recordWrite(Closure $write, string $title): static
    {
        return $this->successNotificationTitle(self::chrome($title))
            ->defaultAction(static function (Action $action, Model $record) use ($write): void {
                $action->process(static fn (Model $record): mixed => $write($record), ['record' => $record]) ? $action->success() : $action->failure();
            });
    }

    /**
     * A preset's own work, v5's default `action()` closure: the page runs it on its call route,
     * and where none routes it the preset draws as it did without one. `action()` replaces it.
     */
    protected function defaultAction(Closure $callback): static
    {
        $this->action($callback);
        $this->callbackIsDefault = true;

        return $this;
    }

    /**
     * Whether the action() closure names the parameter.
     *
     * @internal
     */
    public function callbackAsks(string $name): bool
    {
        return $this->callback !== null && array_any(new ReflectionFunction($this->callback)->getParameters(), static fn (ReflectionParameter $parameter): bool => $parameter->getName() === $name);
    }

    /** Whether the page runs this action's action() closure on its call route. */
    public function hasCallback(): bool
    {
        return $this->callback !== null;
    }

    /**
     * Points the click at the page's call route. Public because the caller is the Page.
     *
     * @internal
     */
    public function routeCallTo(string $url, bool $postsState = false): static
    {
        // The call route is a POST; a preset's DELETE or PUT names its own route's verb.
        $this->forgetProp('method');
        $this->routedCall = $url;
        $this->prop('action', $url);

        // An action of a page form posts the form's state with its call (ADR-0172).
        return $postsState ? $this->prop('postsState', true) : $this;
    }

    /**
     * Whether a call names its row: a row action, or an action its modal draws.
     *
     * @internal
     */
    public function callNamesRecord(): bool
    {
        return $this->placeholderScope === PlaceholderScope::Row;
    }

    /**
     * Whether a call names an item of the repeater or builder drawing this action (ADR-0172).
     *
     * @internal
     */
    public function callNamesItem(): bool
    {
        return $this->placeholderScope === PlaceholderScope::Item;
    }

    /** @internal */
    public function requireCallKey(): string
    {
        return $this->deriveKey() ?? throw new LogicException(sprintf('The action "%s" runs its action() closure on the page\'s call route, which names it by key, and it has no key() or literal label. Give it one: ->key(\'%s\').', $this->reactiveScopeLabel(), Str::slug($this->reactiveScopeLabel())));
    }

    /**
     * Runs the action() closure, as v5's call() does. The page passes `record`, `records`, `data`,
     * `arguments` and `page`; `action` is this action.
     *
     * @param  array<string, mixed>  $named
     */
    public function call(array $named = []): mixed
    {
        return $this->evaluate($this->callback, ['action' => $this, ...$named]);
    }

    /** v5's: the call succeeded, whatever the selection says. */
    public function success(): void
    {
        $this->status = ActionStatus::Success;
    }

    /** v5's: the call failed, so the failure notification and redirect follow. */
    public function failure(): void
    {
        $this->status = ActionStatus::Failure;
    }

    /** v5's: as set, else a failure when individual authorization dropped part of the selection. */
    public function getStatus(): ActionStatus
    {
        if ($this->status !== null) {
            return $this->status;
        }

        return $this->totalSelectedRecordsCount === null || $this->successfulSelectedRecordsCount === $this->totalSelectedRecordsCount
            ? ActionStatus::Success
            : ActionStatus::Failure;
    }

    /**
     * v5's per record check on a selection: a Gate ability every record is inspected against, a
     * closure receiving `$record` that answers a bool or an authorization Response, or `true` for
     * the page's own per record check (a resource's `delete`, `forceDelete` or `restore` for the
     * bulk presets). Records it refuses are left out of `$records`, and the failure notification's
     * body gathers the refusals' messages.
     */
    public function authorizeIndividualRecords(bool|string|UnitEnum|Closure|null $callback = true): static
    {
        $this->authorizeIndividualRecords = $callback;

        return $this;
    }

    /**
     * Counts the selection the call hands `$records`, each counted a success until refused or
     * reported. Public because the caller is the Page.
     *
     * @internal
     */
    public function countSelectedRecords(int $count): void
    {
        $this->totalSelectedRecordsCount = $count;
        $this->successfulSelectedRecordsCount = $count;
    }

    /** v5's: one selected record could not be processed, so the call is a failure. */
    public function reportBulkProcessingFailure(): void
    {
        $this->bulkProcessingFailureWithoutMessageCount++;
        $this->successfulSelectedRecordsCount--;
    }

    /**
     * v5's `getFailureNotificationNamedInjections()` counts, for a title closure.
     *
     * @return array<string, mixed>
     */
    protected function failureNotificationNamed(): array
    {
        $total = $this->totalSelectedRecordsCount ?? 0;

        return [
            'successCount' => $this->successfulSelectedRecordsCount,
            'failureCount' => $total - $this->successfulSelectedRecordsCount,
            'totalCount' => $total,
            'isAll' => $this->successfulSelectedRecordsCount === 0,
        ];
    }

    /** v5's: the body line for refusals carrying no message, given `$count` and `$total`. */
    public function missingBulkAuthorizationFailureNotificationMessage(string|Closure|null $message): static
    {
        $this->missingBulkAuthorizationFailureNotificationMessage = $message;

        return $this;
    }

    /** v5's: the body line for processing failures carrying no message, given `$count` and `$total`. */
    public function missingBulkProcessingFailureNotificationMessage(string|Closure|null $message): static
    {
        $this->missingBulkProcessingFailureNotificationMessage = $message;

        return $this;
    }

    /**
     * Binds the page's per record resolver. Public because the caller is the Page.
     *
     * @internal
     *
     * @param  Closure(self): ?Closure  $resolver
     */
    public function defaultIndividualRecordAuthorizationUsing(Closure $resolver): static
    {
        $this->defaultIndividualRecordAuthorization = $resolver;

        return $this;
    }

    /**
     * Whether the selection leaves a record in, counting toward v5's status: a selection this check
     * thinned is a failure. Each refusal's message is gathered once for the failure notification.
     *
     * @internal
     */
    public function authorizesIndividualRecord(mixed $record): bool
    {
        if ($this->authorizeIndividualRecords === null || $this->authorizeIndividualRecords === false) {
            return true;
        }

        $response = $this->individualRecordAuthorizationResponse($record);

        if ($response->denied()) {
            $this->successfulSelectedRecordsCount--;

            $message = $response->message();

            if (filled($message)) {
                $this->bulkAuthorizationFailureMessages = array_values(array_unique([...$this->bulkAuthorizationFailureMessages, $message]));
            } else {
                $this->bulkAuthorizationFailureWithoutMessageCount++;
            }
        }

        return $response->allowed();
    }

    private function individualRecordAuthorizationResponse(mixed $record): Response
    {
        $check = $this->authorizeIndividualRecords;

        if (is_string($check) || $check instanceof UnitEnum) {
            return Gate::inspect($check instanceof BackedEnum ? (string) $check->value : ($check instanceof UnitEnum ? $check->name : $check), [$record]);
        }

        $resolver = $check instanceof Closure || $this->defaultIndividualRecordAuthorization === null ? null : ($this->defaultIndividualRecordAuthorization)($this);

        if ($check instanceof Closure) {
            $answer = $this->evaluate($check, ['record' => $record]);
        } elseif ($resolver instanceof Closure) {
            $answer = $resolver($record);
        } else {
            throw new LogicException(sprintf('The action "%s" calls authorizeIndividualRecords(true), and its page offers no per record check for it. Pass a Gate ability or a closure.', $this->reactiveScopeLabel()));
        }

        return match (true) {
            $answer instanceof Response => $answer,
            (bool) $answer => Response::allow(),
            default => Response::deny(),
        };
    }

    /**
     * v5's failure body (`CanNotify::getFailureNotificationBody()`): the gathered refusals, the
     * missing authorization line, then the missing processing line, one per line.
     */
    protected function defaultFailureNotificationBody(): ?string
    {
        $messages = $this->bulkAuthorizationFailureMessages;

        foreach ([[$this->bulkAuthorizationFailureWithoutMessageCount, $this->missingBulkAuthorizationFailureNotificationMessage], [$this->bulkProcessingFailureWithoutMessageCount, $this->missingBulkProcessingFailureNotificationMessage]] as [$count, $message]) {
            if ($count === 0) {
                continue;
            }

            $missing = $this->evaluate($message, [
                'count' => $count,
                'failureCount' => $count,
                'isAll' => $count === $this->totalSelectedRecordsCount,
                'total' => $this->totalSelectedRecordsCount,
                'totalCount' => $this->totalSelectedRecordsCount,
            ]);

            if (is_string($missing) && $missing !== '') {
                $messages[] = $missing;
            }
        }

        return $messages === [] ? null : implode("\n", $messages);
    }

    /** v5's `rateLimit()`: calls allowed per reader and action each minute, then the rate limited toast. */
    public function rateLimit(int|Closure|null $maxAttempts): static
    {
        $this->rateLimit = $maxAttempts;

        return $this;
    }

    public function getRateLimit(): ?int
    {
        $limit = $this->evaluate($this->rateLimit);

        return is_int($limit) ? $limit : null;
    }

    /** v5's `using()`: replaces the work a preset does by default, receiving what its closure would. */
    public function using(?Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    /**
     * v5's `process()`: runs `using()` if set, else the preset's default.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function process(?Closure $default, array $parameters = []): mixed
    {
        return $this->evaluate($this->using ?? $default, $parameters);
    }

    /** Whether this action's click runs a closure that writes the enclosing form's state. */
    public function writesState(): bool
    {
        return $this->writesState !== null;
    }

    /**
     * Runs the closure that writes the form's state, on the pass its click sent. Public because the
     * caller is the Form.
     *
     * @param  array<string, mixed>  $named
     */
    public function callWritingState(array $named = []): void
    {
        try {
            $this->callBefore($named);
            $this->evaluate($this->writesState, $named);
            $this->callAfter($named);
        } catch (Halt|Cancel) {
            // What the closures wrote before stopping stands, as v5's component state does.
        }
    }

    #[\Override]
    public function needsReactivity(): bool
    {
        return $this->writesState !== null || parent::needsReactivity();
    }

    /**
     * A modal form submitting to action(). Excludes url() and a confirmation. A closure is v5's
     * (`HasSchema::getSchema()`): it returns the components, asked with the action's injections when
     * a walker first needs them, again when the record or arguments change, and not before the
     * action holds a record when it asks for one.
     *
     * @param  array<Component>|Closure  $components
     */
    #[\Override]
    public function schema(array|Closure $components): static
    {
        if ($this->isWizard) {
            throw new InvalidArgumentException('An action declares either steps() or schema(), not both, because the steps ARE the modal body.');
        }

        if ($this->hasProp('url')) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
        }

        if ($this->requiresConfirmation && $this->confirmationIsDefault && $components !== []) {
            $this->requiresConfirmation = false;
        }

        if ($this->requiresConfirmation) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->hasForm = $components !== [];

        if ($components instanceof Closure) {
            $this->schemaUsing = $components;
            $this->schemaAskedWith = null;

            return parent::schema([]);
        }

        $this->schemaUsing = null;

        return parent::schema($components);
    }

    /** The modal's fields post outside the form that holds the action, so a form's seed and save names stop here. */
    #[\Override]
    public function seedComponents(): array
    {
        return [$this];
    }

    #[\Override]
    protected function componentChildren(): array
    {
        if ($this->schemaUsing === null || ($this->record === null && self::asksForRecord($this->schemaUsing))) {
            return parent::componentChildren();
        }

        $with = [$this->record, $this->getArguments()];

        if ($this->schemaAskedWith !== $with) {
            $this->schemaAskedWith = $with;
            // v5 hands its Schema as `$schema`, `$form` and `$infolist` (actions/src/Concerns/HasSchema.php:47-51); Oriel's is the modal's Form.
            $schema = Form::make()->record($this->record);
            $components = $this->evaluate($this->schemaUsing, ['schema' => $schema, 'form' => $schema, 'infolist' => $schema]);
            $components = $components instanceof Form ? $components->getComponents() : $components ?? [];

            if (! is_array($components) || ! array_all($components, static fn (mixed $component): bool => $component instanceof Component)) {
                throw new InvalidArgumentException(sprintf('The schema closure of the action "%s" returns a list of components or the Form it was handed as $schema.', $this->key ?? '?'));
            }

            // v5 opens no modal for a schema with no components (HasSchema.php:53-59, InteractsWithActions.php:515).
            $this->hasForm = $components !== [];

            /** @var array<Component> $components */
            parent::schema(array_values($components));
        }

        return parent::componentChildren();
    }

    /** @internal */
    protected function schemaReadsRecord(): bool
    {
        return $this->schemaUsing !== null && self::asksForRecord($this->schemaUsing);
    }

    #[\Override]
    public function __clone(): void
    {
        parent::__clone();

        // A copy asks the closure again with its own record.
        if ($this->schemaUsing !== null) {
            $this->schemaAskedWith = null;
            parent::schema([]);
        }
    }

    /**
     * Commits the enclosing form through its Form::saveUsing() endpoint: a third click behaviour,
     * exclusive with url() and action().
     */
    public function savesForm(bool $condition = true): static
    {
        if (! $condition) {
            return $this;
        }

        foreach (['url', 'action'] as $conflicting) {
            if ($this->hasProp($conflicting) || $this->callback !== null) {
                throw new InvalidArgumentException('An action that saves its form has no url of its own: the endpoint is the form\'s, declared by Form::saveUsing().');
            }
        }

        return $this->prop('savesForm', true);
    }

    public function savesEnclosingForm(): bool
    {
        return $this->propValue('savesForm') === true;
    }

    /** An action has exactly one click behaviour. */
    private function guardExclusive(string $conflicting): void
    {
        if ($this->hasProp('savesForm')) {
            throw new InvalidArgumentException('An action that saves its form has no url of its own: the endpoint is the form\'s, declared by Form::saveUsing().');
        }

        if ($this->hasProp($conflicting)) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }
    }

    /** The HTTP verb action() sends, lowercased; a url() navigates with GET, so it takes none. */
    public function method(string $method): static
    {
        $normalized = strtolower(trim($method));

        if (! in_array($normalized, self::METHODS, true)) {
            throw new InvalidArgumentException(sprintf('The method "%s" is not one an action sends; use one of %s.', $method, implode(', ', self::METHODS)));
        }

        $this->methodDeclared = true;
        $this->refuseMethodBesideUrl();

        return $this->propUnless('method', $normalized, 'post');
    }

    private function refuseMethodBesideUrl(): void
    {
        if ($this->methodDeclared && $this->hasProp('url')) {
            throw new InvalidArgumentException('An action with url() navigates with GET, so method() would reach nothing. Drop method(), or post through action() instead.');
        }

        if ($this->methodDeclared && $this->postsToUrl) {
            throw new InvalidArgumentException('An action with postToUrl() posts its url as a form does, so method() would reach nothing. Drop method(), or send another verb through action(\'/url\') instead.');
        }
    }

    public function color(string|Closure $color): static
    {
        $this->declaredColor = $color;

        return $this->propUnlessResolved('color', $color, 'primary');
    }

    public function disabled(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('disabled', $condition, false);
    }

    #[\Override]
    protected function cutsDisabledCascade(): bool
    {
        return true;
    }

    /**
     * A closure reading form state counts as enabled here, as a field's does, since no state is
     * held.
     */
    public function isDisabled(): bool
    {
        $disabled = $this->propValue('disabled');

        // A condition reading `$get` counts once the form's state is known (the call route's posted state, ADR-0172).
        return (! ($disabled instanceof Closure && self::readsState($disabled) && $this->reactiveContext()?->state->isAvailable() !== true) && ! $this->leftForRowChrome($disabled) && (bool) $this->evaluate($disabled))
            || (! $this->authorizationLeftForRow() && $this->isDisabledByAuthorization());
    }

    /** As isDisabled(), asked of a row's record, as v5 asks it of the action cloned for the row. */
    public function isDisabledForRecord(mixed $record): bool
    {
        $disabled = $this->propValue('disabled');

        if ($this->authorizationLeftForRow() && $this->forRecord($record, $this->isDisabledByAuthorization(...))) {
            return true;
        }

        return $this->leftForRowChrome($disabled) ? (bool) $this->evaluate($disabled, ['record' => $record]) : $this->isDisabled();
    }

    /** As refusedUnderNotification(), asked of a row's record, as isDisabledForRecord() asks. */
    public function refusedUnderNotificationForRecord(mixed $record): ?Response
    {
        return $this->authorizationLeftForRow() ? $this->forRecord($record, $this->refusedUnderNotification(...)) : $this->refusedUnderNotification();
    }

    /**
     * Whether this row action's authorization reads its row: asked per row, as its visibility is.
     *
     * @internal
     */
    public function authorizationLeftForRow(): bool
    {
        return $this->isMarkedPerRow() && $this->record === null && $this->asksAuthorization();
    }

    /**
     * Asks `$ask` as the action cloned for this row would answer it, as v5 binds the row's record.
     *
     * @template T
     *
     * @param  Closure(): T  $ask
     * @return T
     */
    private function forRecord(mixed $record, Closure $ask): mixed
    {
        $held = $this->record;
        $this->record = match (true) {
            $record instanceof Model => $record,
            // A records() row, keyed by its column names.
            is_array($record) => array_filter($record, is_string(...), ARRAY_FILTER_USE_KEY),
            default => null,
        };

        try {
            return $ask();
        } finally {
            $this->record = $held;
        }
    }

    #[\Override]
    public function isVisibleWith(array $named): bool
    {
        return parent::isVisibleWith($named)
            && ($this->authorizationAskedApart || $this->authorizationLeftForRow() || $this->isAuthorizedOrNotHiddenWhenUnauthorized());
    }

    #[\Override]
    public function recordConditionsHold(mixed $record): bool
    {
        return parent::recordConditionsHold($record)
            && ($this->authorizationAskedApart || ! $this->authorizationLeftForRow() || $this->forRecord($record, $this->isAuthorizedOrNotHiddenWhenUnauthorized(...)));
    }

    #[\Override]
    public function visibilityReadsRecord(): bool
    {
        return parent::visibilityReadsRecord() || ($this->record === null && $this->asksAuthorization());
    }

    /**
     * Whether a visible() or hidden() condition reads the record, authorization left out.
     *
     * @internal
     */
    public function visibilityConditionsReadRecord(): bool
    {
        return parent::visibilityReadsRecord();
    }

    /**
     * A row action's label, icon, tooltip, color or disabled closure reading `$record` is left
     * off the node and resolved for each row onto the row's `_actionProps` (ADR-0160).
     */
    protected function leftForRowChrome(mixed $value): bool
    {
        return $this->isMarkedPerRow() && $this->record === null && $value instanceof Closure && self::asksForRecord($value);
    }

    /** @internal */
    public function resolvesChromePerRow(): bool
    {
        return $this->postsToUrlPerRow()
            || ($this->authorizationLeftForRow() && $this->hasAuthorizationTooltip())
            || array_any([$this->propValue('label'), $this->propValue('color'), $this->propValue('disabled'), $this->icon, $this->tooltip, ...$this->modal], $this->leftForRowChrome(...));
    }

    /**
     * The chrome this row's record resolves, past the defaults a renderer assumes: label always,
     * color unless primary outside a menu, disabled only when true, icon and tooltip only when set.
     *
     * @internal
     *
     * @return array<string, string|true|array<string, string>>
     */
    public function chromeForRecord(mixed $record): array
    {
        $chrome = [];

        if ($this->postsToUrlPerRow()) {
            $url = $this->evaluate($this->propValue('action'), ['record' => $record]);
            $chrome['action'] = $this->assertPostableUrl(is_string($url) ? $url : throw new InvalidArgumentException(sprintf('The url() closure of the action "%s" resolved to %s, where a url is posted to.', $this->reactiveScopeLabel(), get_debug_type($url))));

            // Sealed to this row's own url, which the handler rebuilds from the row it holds.
            if ($this->getArguments() !== []) {
                $chrome['arguments'] = SealedArguments::seal('post '.$chrome['action'], $this->getArguments(), $this->reactiveScopeLabel());
            }
        }

        foreach (['label' => $this->propValue('label'), 'color' => $this->propValue('color'), 'disabled' => $this->propValue('disabled'), 'icon' => $this->icon, 'tooltip' => $this->tooltip] as $name => $value) {
            if (! $this->leftForRowChrome($value)) {
                continue;
            }

            $resolved = $this->evaluate($value, ['record' => $record]);

            if ($name === 'disabled') {
                if ((bool) $resolved) {
                    $chrome['disabled'] = true;
                }

                continue;
            }

            if ($resolved === null || $resolved === '' || ($name === 'color' && $resolved === 'primary' && $this->menu?->drawsMenu() !== true)) {
                continue;
            }

            if (! is_string($resolved)) {
                throw new InvalidArgumentException(sprintf('The %s() closure of the row action "%s" resolved to %s, where a string is drawn.', $name, $this->keyValue() ?? '', get_debug_type($resolved)));
            }

            $chrome[$name] = $resolved;
        }

        if ($this->authorizationLeftForRow() && $this->forRecord($record, $this->isDisabledByAuthorization(...))) {
            $chrome['disabled'] = true;
            $tooltip = $this->forRecord($record, $this->authorizationTooltipText(...));

            if (is_string($tooltip) && $tooltip !== '') {
                $chrome['tooltip'] = $tooltip;
            }
        }

        // The modal's own text, merged over the node's `modal` by the renderer.
        foreach ($this->modal as $key => $value) {
            if (! $this->leftForRowChrome($value)) {
                continue;
            }

            $resolved = $this->evaluate($value, ['record' => $record]);

            // A confirmation heading equal to the label is what the node already falls back to.
            if ($resolved === null || $resolved === '' || ($key === 'heading' && $this->requiresConfirmation && $resolved === $this->propValue('label'))) {
                continue;
            }

            if (! is_string($resolved)) {
                throw new InvalidArgumentException(sprintf('The modal %s closure of the row action "%s" resolved to %s, where a string is drawn.', $key, $this->keyValue() ?? '', get_debug_type($resolved)));
            }

            $chrome['modal'][$key] = $resolved;
        }

        return $chrome;
    }

    #[\Deprecated('Use visible(): a closure naming `$record` is asked once per row, and against the page record in a header.')]
    public function visibleForRecord(Closure $callback): static
    {
        return $this->visible($callback);
    }

    #[\Deprecated('Use hidden(), as visibleForRecord() says.')]
    public function hiddenForRecord(Closure $callback): static
    {
        return $this->hidden($callback);
    }

    /**
     * Whether every group around this action, at any depth, is visible for the record. @internal
     */
    public function groupsAllow(mixed $record): bool
    {
        return $this->group?->isVisibleForRecordWithParents($record) ?? true;
    }

    /** @internal */
    public function hiddenWithItsGroup(): bool
    {
        return $this->group?->hidesPerRow() ?? false;
    }

    /** @internal */
    public function drawnInMenuOf(ActionGroup $group): static
    {
        $this->menu = $group;

        return $this;
    }

    /** A group's menu draws the grouped icon, a table the table icon, as v5's `getIcon(default:)`. */
    protected function defaultIcon(): mixed
    {
        if ($this->menu !== null) {
            return $this->menu->drawsMenu() ? $this->evaluate($this->groupedIcon) : null;
        }

        $inTable = $this->opener === null && in_array($this->placeholderScope, [PlaceholderScope::Row, PlaceholderScope::Toolbar], true);

        return $inTable ? $this->evaluate($this->tableIcon) : null;
    }

    /** @internal */
    public function within(ActionGroup $group): static
    {
        $this->group = $group;

        return $this;
    }

    /**
     * Checked before the table walks rows, so a record-blind table pays nothing and emits no
     * reserved key.
     */
    public function hasRecordVisibility(): bool
    {
        return $this->isAskedPerRow();
    }

    public function isVisibleForRecord(mixed $record): bool
    {
        if (! $this->isAskedPerRow()) {
            return $this->recordConditionsHold($record);
        }

        // A row asks it from the walk, the default record action and the row's own action: once per request, reader and row.
        return ($this->rowVisibility ??= new RequestMemo)->remember(fn (): bool => $this->recordConditionsHold($record), [RequestMemo::subject($record), $this->visibilityDeclaration(), $this->record]);
    }

    /**
     * A row action whose url() closure reads `$record`, as v5's url(Closure) does: its table
     * resolves it for each row onto the row's `_actionUrls`, by this action's key, and the node
     * carries no url. A `{key}` template stays one string the renderer fills.
     *
     * @internal
     */
    public function resolvesUrlPerRow(): bool
    {
        $url = $this->propValue('url');

        return $this->isMarkedPerRow() && $this->record === null && $url instanceof Closure && self::asksForRecord($url);
    }

    /**
     * Points the async selects its modal draws at an options route, for an action outside a form
     * or a table, which wire their own (a page header action's, ADR-0160).
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->injectAsyncOptionUrls([$this], $urlFor);

        return $this;
    }

    /**
     * Gives the fields of a modal that has no form around it the context a form would, so a
     * ModalTableSelect builds the table the page's deferral walk registers.
     *
     * @internal
     */
    public function giveModalFieldsContext(): void
    {
        foreach ($this->componentChildren() as $child) {
            $child->applyReactiveContext(ReactiveContext::recordOnly($this->record));
        }
    }

    /** The async select its modal draws by that name, unless the action or the field is hidden or disabled. */
    public function findAsyncSelect(string $name, ?FormState $state = null): Select|ModalTableSelect|null
    {
        foreach ($this->componentChildren() as $child) {
            $child->applyReactiveContext(ReactiveContext::forSearch($this->record, $state));
        }

        return $this->answerableAsyncSelect([$this], $name);
    }

    /** A row action posting with postToUrl() to a url its closure resolves from `$record`. */
    private function postsToUrlPerRow(): bool
    {
        return $this->postsToUrl && $this->leftForRowChrome($this->propValue('action'));
    }

    /**
     * v5's postToUrl() posts a form carrying the reader's CSRF token, so the url stays on this
     * application's origin, as a notification's does (ADR-0169 amendment 3).
     */
    private function assertPostableUrl(string $url): string
    {
        if (! Notification::isSameOriginUrl($url, url('/'))) {
            throw new InvalidArgumentException(sprintf('The action "%s" posts with postToUrl() to "%s", which is not on this application\'s own origin: the post carries the reader\'s CSRF token.', $this->reactiveScopeLabel(), $url));
        }

        return $url;
    }

    /**
     * v5's `model()` (`InteractsWithRecord`): the model class the action works on.
     *
     * @param  class-string<Model>|Closure|null  $model
     */
    public function model(string|Closure|null $model): static
    {
        $this->model = $model;

        return $this;
    }

    /** @return class-string<Model>|null */
    public function getCustomModel(): ?string
    {
        $model = $this->evaluate($this->model);

        /** @var class-string<Model>|null */
        return is_string($model) && is_a($model, Model::class, true) ? $model : null;
    }

    /**
     * v5's `getModel()`: the action's own, else its table's, else its record's class.
     *
     * @return class-string<Model>|null
     */
    public function getModel(): ?string
    {
        return $this->getCustomModel() ?? $this->tableModel ?? ($this->record instanceof Model ? $this->record::class : null) ?? ($this->defaultModel === null ? null : ($this->defaultModel)($this));
    }

    /**
     * Lends the model of the table that draws this action. Public because the caller is the Page.
     *
     * @internal
     *
     * @param  class-string<Model>|null  $model
     */
    public function tableModel(?string $model): static
    {
        $this->tableModel = $model;

        return $this;
    }

    /** Drops a preset's modal heading and labels, for one a url() turns into a link. */
    protected function forgetModalChrome(): void
    {
        $this->modal = [];
    }

    /** Whether a click navigates, as v5's getUrl() answers. */
    public function hasUrl(): bool
    {
        return $this->hasProp('url');
    }

    /** Whether action() names a route to post to. */
    public function postsToRoute(): bool
    {
        return $this->hasProp('action');
    }

    /** @internal */
    public function urlForRecord(mixed $record): string
    {
        $url = $this->evaluate($this->propValue('url'), ['record' => $record]);

        if (! is_string($url)) {
            throw new InvalidArgumentException(sprintf('The url() closure of the action "%s" resolved to %s. It is asked for the url while the page draws, not run on click, so return the url as a string and do the work in the route it names.', $this->reactiveScopeLabel(), get_debug_type($url)));
        }

        PlaceholderScope::Row->assert($url);

        return $url;
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function resolvableProps(): array
    {
        $props = parent::resolvableProps();

        if ($this->resolvesUrlPerRow()) {
            unset($props['url']);
        }

        if ($this->postsToUrlPerRow()) {
            unset($props['action']);
        }

        foreach (['label', 'color', 'disabled'] as $name) {
            if (array_key_exists($name, $props) && $this->leftForRowChrome($props[$name])) {
                unset($props[$name]);
            }
        }

        return $props;
    }

    /**
     * Refused: iconButton() is the icon-only action, with its label kept as the accessible name.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() is not supported on an action. For an icon-only button call icon() and iconButton(): the icon is drawn alone and the label stays the accessible name.');
    }

    /** v5's name, read by the address that opens a row action (ADR-0168). */
    public function isConfirmationRequired(): bool
    {
        return $this->requiresConfirmation;
    }

    public function requiresConfirmation(bool $condition = true): static
    {
        if ($condition && $this->hasForm) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->requiresConfirmation = $condition;
        $this->confirmationIsDefault = false;

        return $this;
    }

    /**
     * Prefill for a form modal. Unset: opens on the field defaults with no fetch. true: GETs the
     * action's own url. A string or closure: GETs that url. An array: the data rides the node, no
     * round trip (so it cannot depend on a table selection, which exists only client side).
     * Checked in resolveProps() so it may precede schema().
     *
     * @param  bool|string|array<string, mixed>|Closure  $prefill
     */
    public function prefill(bool|string|array|Closure $prefill = true): static
    {
        $this->prefill = $prefill;
        $this->prefillIsData = false;

        return $this;
    }

    /**
     * Whether prefill() or fillForm() was declared, for a preset filling its form by default.
     *
     * @internal
     */
    public function declaresPrefill(): bool
    {
        return $this->prefill !== null;
    }

    /**
     * prefill() with data only, an array or a closure returning one, which rides the node. Null
     * clears it.
     *
     * @param  array<string, mixed>|Closure|null  $data
     */
    public function fillForm(array|Closure|null $data): static
    {
        $this->prefill = $data;
        $this->prefillIsData = $data !== null;

        return $this;
    }

    /** Keeps a form modal open after a successful submit (create another). */
    public function keepOpen(bool|Closure $condition = true): static
    {
        $this->keepOpen = $condition;

        return $this;
    }

    /**
     * Emitted only when explicit, so each context keeps its own default (a button on a page or
     * row, a link in a toast).
     */
    public function button(): static
    {
        $this->variant = 'button';

        return $this;
    }

    /** On a stored notification, closing deletes it, as v5's panel does (ADR-0169 amendment). */
    public function close(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('close', $condition, false);
    }

    public function markAsRead(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('markAsRead', $condition, false);
    }

    public function markAsUnread(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('markAsUnread', $condition, false);
    }

    /**
     * v5's `dispatch()` on a notification's action, stored or a toast: the click fires a browser event on
     * `window`, as `Effect::event()` does, with `$data` as its detail (ADR-0169 amendment 3).
     *
     * @param  array<array-key, mixed>  $data
     */
    public function dispatch(string $event, array $data = []): static
    {
        Effect::assertValidEventName($event);
        $this->prop('event', $event);

        return $data === [] ? $this->forgetProp('eventData') : $this->prop('eventData', $data);
    }

    public function link(): static
    {
        $this->variant = 'link';

        return $this;
    }

    /** Draws the icon() alone; the label stays the accessible name and is the default tooltip. */
    public function iconButton(): static
    {
        $this->variant = 'iconButton';

        return $this;
    }

    /**
     * Refused on a link, which has no fill to take away. The colour still applies: the outline
     * variant is colour neutral, so the renderer adds the colour's foreground class.
     */
    public function outlined(bool|Closure $condition = true): static
    {
        $this->outlined = $condition;

        return $this;
    }

    /**
     * Mousetrap spelling (`mod+s`, `ctrl+k`); `mod` is Command on a Mac, Control elsewhere.
     * Validated at construction, so a typo fails where it is written.
     *
     * @param  string|list<string>  $bindings
     */
    public function keyBindings(string|array $bindings): static
    {
        $list = is_string($bindings) ? [$bindings] : $bindings;

        foreach ($list as $binding) {
            if (trim($binding) === '') {
                throw new InvalidArgumentException('A key binding is a non-empty string such as "mod+s".');
            }

            KeyBinding::assertValid($binding);
        }

        $this->keyBindings = $list;

        return $this;
    }

    public function carriesKeyBindings(): bool
    {
        return $this->keyBindings !== [];
    }

    /** `badge(null)` clears the badge, as does a closure resolving to null. */
    public function badge(string|int|float|Closure|null $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    /** Refused at serialization without a badge. */
    public function badgeColor(string|Closure $color): static
    {
        $this->badgeColor = $color;

        return $this;
    }

    /**
     * RAW: names and values reach the DOM as written (see docs/security-audit.md).
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('trigger', $attributes, $merge);
    }

    /**
     * A notification refuses a form modal. Read from the builder so the check never serializes the
     * schema.
     */
    public function opensFormModal(): bool
    {
        $this->componentChildren();

        return $this->hasForm;
    }

    /**
     * A toast has no button default, so the variant is resolved here.
     *
     * @return array<string, mixed>
     */
    public function toNotificationNode(): array
    {
        $this->drawnInNotification = true;

        try {
            $node = $this->toNode();
        } finally {
            $this->drawnInNotification = false;
        }

        /** @var array<string, mixed> $props */
        $props = $node['props'] ?? [];
        $props['variant'] = $this->variant ?? 'link';
        $node['props'] = $props;

        if ($props['variant'] === 'link' && ($props['outlined'] ?? false) === true) {
            throw new InvalidArgumentException(sprintf('The action "%s" is outlined() and a toast draws it as a link, which has no fill to take away. Call button() as well, or drop outlined().', $this->reactiveScopeLabel()));
        }

        return $node;
    }

    /**
     * The relationship repeaters a modal's own form draws, by name, for the manager save check. One
     * inside a relation container is refused by the container, and one in a nested action's modal
     * posts to that action's own url, so the walk looks in neither.
     *
     * @param  list<Component>  $components
     * @return list<string>
     */
    private static function relationshipRepeaterNamesIn(array $components): array
    {
        $names = [];

        Component::walkComponents($components, static function (Component $component) use (&$names): ?bool {
            $name = $component->propValue('name');

            if (! $component instanceof Repeater || ! $component->hasRelationship() || ! is_string($name)) {
                return null;
            }

            $names[] = $name;

            return false;
        }, Component::STOP_AT_FORM | Component::STOP_AT_ACTION | Component::STATE_SLOTS_ONLY | Component::STOP_AT_RELATION_CONTAINER);

        return $names;
    }

    /**
     * Whether this form modal prefills by fetching $path for the row $key: under prefill() it
     * fetches its own action url, under prefill('...') the url named, `{key}` substituted encoded,
     * as the renderer fills it. A closure is not resolved, since it may read a record the caller
     * does not lend.
     */
    public function prefillsFrom(string $path, string $key): bool
    {
        $url = $this->prefill === true ? $this->propValue('action') : $this->prefill;

        if (! is_string($url)) {
            return false;
        }

        $fetched = parse_url(str_replace('{key}', rawurlencode($key), $url), PHP_URL_PATH);

        return is_string($fetched) && trim(rawurldecode($fetched), '/') === trim($path, '/');
    }

    /**
     * The state keys this modal's form draws: a field's first name segment, and a relation
     * container's fields by their full names, uncut, since its state is keyed flat (`profile.bio`).
     * A nested action, table or form posts elsewhere and is not walked. Visibility is not judged,
     * since it can turn on state.
     *
     * @return list<string>
     */
    public function drawnStateKeys(): array
    {
        return array_values(array_unique(self::stateKeysIn([...$this->componentChildren(), ...$this->slotComponents()])));
    }

    /**
     * @param  list<Component>  $components
     * @return list<string>
     */
    private static function stateKeysIn(array $components): array
    {
        $keys = [];

        Component::walkComponents($components, static function (Component $component) use (&$keys): ?bool {
            if ($component instanceof CanEntangleWithSingularRelationships && $component->getRelationshipName() !== null) {
                $keys = [...$keys, ...$component->fieldNames()];

                return false;
            }

            if ($component instanceof ActionGroup || $component instanceof Table) {
                return false;
            }

            $name = $component instanceof Field ? $component->propValue('name') : null;

            if (is_string($name) && $name !== '') {
                $keys[] = StatePath::owner($name);
            }

            return null;
        }, Component::STOP_AT_FORM | Component::STOP_AT_ACTION | Component::STATE_SLOTS_ONLY | Component::STOP_AT_RELATION_CONTAINER);

        return $keys;
    }

    /**
     * The raw url, action and string prefill for the table's {token} placeholder guards, read from
     * the builder so registration never serializes the schema. A closure is checked once it
     * resolves, in resolveProps().
     *
     * @return list<string>
     */
    public function placeholderCandidates(): array
    {
        $candidates = [];

        foreach (['url', 'action'] as $key) {
            $value = $this->propValue($key);

            if (is_string($value)) {
                $candidates[] = $value;
            }
        }

        if (is_string($this->prefill)) {
            $candidates[] = $this->prefill;
        }

        // An action the modal draws carries its own url/action, so the scan must reach it too
        foreach ($this->slotActions() as $drawn) {
            $candidates = [...$candidates, ...$drawn->placeholderCandidates()];
        }

        return $candidates;
    }

    /**
     * What `$record` resolves to in this action's closures and in its modal's. A resource record
     * page hands its header actions the page's record; a row action is handed its row's when its
     * modal is drawn, a records() table's row as its array (v5's InteractsWithRecord::record()).
     *
     * @param  Model|array<string, mixed>|null  $record
     */
    public function record(Model|array|null $record): static
    {
        $this->record = $record;

        return $this;
    }

    /** For a caller handing a default record: one the author set wins. */
    public function recordUnlessSet(?Model $record): static
    {
        $this->record ??= $record;

        return $this;
    }

    /**
     * Marks the page's answer to this action's own round trip, drawn against the record it
     * resolved, so what named its row to get here is drawn rather than withheld again.
     *
     * @internal
     */
    public function answering(): static
    {
        $this->answering = true;

        return $this;
    }

    /** @return Model|array<string, mixed>|null */
    public function getRecord(): Model|array|null
    {
        return $this->record;
    }

    /** @return array<string, mixed> */
    #[\Override]
    protected function evaluationBag(): array
    {
        $bag = parent::evaluationBag();

        $bag = [...$bag, 'arguments' => $this->getArguments()];

        return $this->record === null ? $bag : [...$bag, 'record' => $this->record, 'model' => $this->record instanceof Model ? $this->record::class : null];
    }

    /**
     * A withheld modal names its row. A formless one says so, since a record and no fields is also
     * a withheld form's shape and nothing the client holds tells the two apart.
     *
     * @return array<string, mixed>
     */
    private function withheldProps(): array
    {
        if ($this->refusedAtMount()) {
            return ['opensAfterMount' => true];
        }

        return [
            'record' => PlaceholderScope::KEY_PLACEHOLDER,
            ...($this->hasMountUsing() || ! $this->hasForm ? ['opensAfterMount' => true] : []),
            ...($this->hasForm || $this->requiresConfirmation ? [] : ['formless' => true]),
        ];
    }

    /**
     * Makes this the second submit of `$parent`'s modal form.
     *
     * @internal
     */
    public function submitsModalOf(self $parent): static
    {
        $this->submitsModalOf = $parent;

        return $this;
    }

    /**
     * What an action's arguments are sealed to and its handler reads them back against: the request
     * it makes, its method and its declared url, which the page and the handler build alike.
     *
     * @internal
     */
    public function requireArgumentsTarget(): string
    {
        return $this->argumentsTarget() ?? throw new LogicException(sprintf('The action "%s" makes no POST of its own, so its request carries no arguments: they ride only an action() that posts, since a query string is logged. Put a value a GET needs in its url.', $this->reactiveScopeLabel()));
    }

    /**
     * These arguments sealed to the request this action makes, or null for one that makes no POST:
     * the arguments a link opened it with (ADR-0168 amendment 3).
     *
     * @internal
     *
     * @param  array<array-key, mixed>  $arguments
     */
    public function sealArguments(array $arguments): ?string
    {
        $target = $this->argumentsTarget();

        return $target === null ? null : SealedArguments::seal($target, $arguments, $this->reactiveScopeLabel());
    }

    /**
     * The request an action's arguments are sealed to, or null for one that makes no POST.
     *
     * @internal
     */
    public function argumentsTarget(): ?string
    {
        // Each row posts to its own url, its arguments sealed to it there (chromeForRecord()).
        if ($this->postsToUrlPerRow()) {
            return null;
        }

        $url = $this->evaluate($this->propValue('action'));
        $method = $this->propValue('method');
        $method = is_string($method) ? $method : 'post';

        return is_string($url) && $url !== '' && $method !== 'get' ? $method.' '.$url : null;
    }

    /**
     * What an action's request carries of its arguments: its own seal where it posts, or, for a
     * second submit, the seal of its parent's arguments with its own merged over them, since the
     * parent's handler reads them. A GET carries nothing, as a query string is logged; its closures
     * still read them.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    private function argumentProps(array $props): array
    {
        foreach ($this->modalFooterActionComponents() as $footer) {
            if ($footer->submitsModalOf === $this) {
                $footer->claimedBySubmitParent = true;
            }
        }

        if ($this->submitsModalOf !== null) {
            return $this->modalSubmitProps();
        }

        if ($this->getArguments() === []) {
            return [];
        }

        $target = $this->argumentsTarget();

        if ($target === null) {
            return [];
        }

        if ($this->propValue('action') instanceof Closure && $this->argumentlessTarget() !== $target) {
            throw new LogicException(sprintf('The action "%s" draws the url it posts to from $arguments (by name, off the action or $component, or through use), or draws a url that changes from one call to the next, and its arguments are sealed to that url, which its handler rebuilds without them. Keep the url independent of the arguments and the same on every call.', $this->reactiveScopeLabel()));
        }

        return ['arguments' => SealedArguments::seal($target, $this->getArguments(), $this->reactiveScopeLabel())];
    }

    /**
     * The request this action makes with no arguments, which is what its handler rebuilds, since it
     * cannot know the instance it was not told about. Measured rather than read off the url
     * closure's parameters, which cannot see the arguments reached through the action itself; null
     * when the url cannot be drawn without them.
     */
    private function argumentlessTarget(): ?string
    {
        $arguments = $this->arguments;
        $this->arguments = null;

        try {
            return $this->argumentsTarget();
        } catch (Throwable) {
            return null;
        } finally {
            $this->arguments = $arguments;
        }
    }

    /** @return array<string, mixed> */
    private function modalSubmitProps(): array
    {
        $parent = $this->submitsModalOf;
        $label = $this->reactiveScopeLabel();

        if ($parent === null) {
            return [];
        }

        if (! $this->claimedBySubmitParent) {
            throw new LogicException(sprintf('The action "%s" was made by makeModalSubmitAction() and is drawn outside the modal footer of the action that made it. It submits that modal\'s form, so give it to that action\'s extraModalFooterActions().', $label));
        }

        if (! $parent->opensFormModal()) {
            throw new LogicException(sprintf('The action "%s" was made by makeModalSubmitAction() on an action with no schema(). It submits its modal\'s form, and a confirmation or a content modal has none.', $label));
        }

        foreach (['url', 'action', 'savesForm'] as $conflicting) {
            if ($this->hasProp($conflicting)) {
                throw new LogicException(sprintf('The action "%s" was made by makeModalSubmitAction(), so it submits its modal\'s form to that action\'s own action(); it declares no %s() of its own.', $label, $conflicting));
            }
        }

        if ($this->hasForm || $this->requiresConfirmation) {
            throw new LogicException(sprintf('The action "%s" was made by makeModalSubmitAction(), so it submits its modal\'s form and opens no modal of its own.', $label));
        }

        $arguments = [...$parent->getArguments(), ...$this->getArguments()];

        return [
            'submitsModal' => true,
            ...($arguments === [] ? [] : ['arguments' => SealedArguments::seal($parent->requireArgumentsTarget(), $arguments, $label)]),
            ...((bool) $this->evaluate($this->keepOpen) ? ['keepsModalOpen' => true] : []),
        ];
    }

    /**
     * Stamps the registration context's placeholder rules so serialization can check what a url(),
     * action() or prefill() closure resolves to. The last registration wins.
     */
    public function placeholderScope(PlaceholderScope $scope, ?self $opener = null, bool|Closure $pathAsksRecord = false, bool|Closure $asksOuterRow = false, bool $tableInRowModal = false): static
    {
        $this->placeholderScope = $scope;
        $this->drawnInModal = $opener !== null;
        // What the opener's modal lends, as v5 hands a nested action its parent's record unless it
        // holds one; null is the row.
        $this->openerRecord = $opener?->lentRecord();
        $this->opener = $opener;
        $this->pathAsksRecord = $pathAsksRecord;
        // A pin lends in place of this table's row, never of the outer one.
        $this->asksOuterRow = $opener !== null ? $opener->asksOuterRow : $asksOuterRow;
        $this->tableInRowModal = $opener !== null ? $opener->tableInRowModal : $tableInRowModal;

        // Forwarded to every action the modal draws: they serialize in this action's context, and
        // in a row that context is the row, whose record they fetch on their own round trips
        foreach ($this->slotDrawn() as [$drawn, $asks]) {
            if ($drawn instanceof Table) {
                // A table in a row's modal names that row as well as its own.
                // Two row modals deep, no row further out than the nearest is lent.
                if ($scope === PlaceholderScope::Row) {
                    $lendsNothing = $this->lentRecord() === null;
                    $namesOuterRow = ! $this->tableInRowModal && ($this->asksRow() || ($lendsNothing && self::asked($asks)));

                    // What was true when registered stays true; a condition chained on later, onto
                    // this action, a group above it or a layout on the way, adds to it.
                    $drawn->drawnInRowModal(fn (): bool => $namesOuterRow || (! $this->tableInRowModal && ($this->asksRow() || ($lendsNothing && self::asked($asks)))));
                }

                continue;
            }

            $drawn->placeholderScope($scope, $this, $asks);
        }

        return $this;
    }

    /**
     * A path flag is a bool, or a closure re-reading the layouts on the way, so a condition chained
     * onto one after registration counts.
     *
     * @internal
     */
    public static function asked(bool|Closure $flag): bool
    {
        return value($flag);
    }

    /**
     * Whether this action's round trips name the outer row of the row modal that draws its table.
     * Read when asked, for the reason on asksLentRow().
     *
     * @internal
     */
    public function asksOuterRow(): bool
    {
        return value($this->asksOuterRow);
    }

    /** What this action's modal lends what it draws: its own record, else its opener's. */
    /** @return Model|array<string, mixed>|null */
    private function lentRecord(): Model|array|null
    {
        return $this->record ?? $this->openerRecord;
    }

    /**
     * Read when asked, not when registered, so a condition chained onto an opener or a group after
     * the table took the action still counts.
     *
     * @internal
     */
    public function asksLentRow(): bool
    {
        return $this->opener !== null && ($this->opener->asksRow() || ($this->openerRecord === null && self::asked($this->pathAsksRecord)));
    }

    /**
     * Whether this action, or anything above it inside the row's modal, is asked its visibility
     * against the row it was drawn with. A row action's own condition reading the record is asked
     * per row where its table draws it, so its round trips name the row to ask it again.
     *
     * @internal
     */
    public function asksRow(): bool
    {
        return $this->asksLentRow() || $this->isAskedPerRow() || $this->hiddenWithItsGroup() || $this->hasRecordVisibility() || $this->isDisabledPerRow() || ($this->drawnInModal && $this->lentRecord() === null && $this->visibilityReadsRecord());
    }

    /**
     * A row action disabled by its record names its row, so the page can refuse it there.
     *
     * @internal
     */
    public function isDisabledPerRow(): bool
    {
        $disabled = $this->propValue('disabled');

        return ($this->isMarkedPerRow() && $disabled instanceof Closure && self::asksForRecord($disabled))
            || ($this->authorizationLeftForRow() && $this->hasAuthorizationTooltip());
    }

    /**
     * Every action this modal's footer and content draw, found as the page's walk finds them:
     * through layouts and groups, never into a form or a table, whose actions answer to their own
     * scope. A group forwards to its own entries, and a nested action to its own modal.
     *
     * @return list<Action|ActionGroup>
     */
    private function slotActions(): array
    {
        $found = [];

        foreach ($this->slotDrawn() as [$drawn]) {
            if (! $drawn instanceof Table) {
                $found[] = $drawn;
            }
        }

        return $found;
    }

    /**
     * The actions and tables this modal draws, each beside whether a layout on the way to it asks
     * its visibility of the record the modal lends.
     *
     * @return list<array{0: Action|ActionGroup|Table, 1: bool|Closure}>
     */
    private function slotDrawn(): array
    {
        $found = [];
        $pending = array_map(static fn (Component $component): array => [$component, false], $this->slotComponents());

        while (($entry = array_shift($pending)) !== null) {
            [$component, $asks] = $entry;

            if ($component instanceof self || $component instanceof ActionGroup || $component instanceof Table) {
                $found[] = [$component, $asks];

                continue;
            }

            foreach ($component->actionSearchChildren() as $child) {
                $pending[] = [$child, static fn (): bool => self::asked($asks) || $component->visibilityReadsRecord()];
            }
        }

        return $found;
    }

    /**
     * This action and every action its modal draws that fetches its row on its own round trip, so
     * a table that cannot find a row by key refuses them all.
     *
     * @internal
     *
     * @return list<Action>
     */
    public function rowRecordFetchers(): array
    {
        $found = $this->namesItsRow() ? [$this] : [];
        $pending = [];

        foreach ($this->slotDrawn() as [$drawn]) {
            // A table in this row's modal names this row beside its own.
            if ($drawn instanceof Table) {
                $found = [...$found, ...$drawn->outerRowFetchers()];
            } else {
                $pending[] = $drawn;
            }
        }

        while (($drawn = array_shift($pending)) !== null) {
            if ($drawn instanceof ActionGroup) {
                array_push($pending, ...$drawn->componentChildren());
            } elseif ($drawn instanceof self) {
                $found = [...$found, ...$drawn->rowRecordFetchers()];
            }
        }

        return $found;
    }

    /**
     * A literal already failed at registration; this catches the closure case.
     *
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>  $chrome
     */
    private function assertResolvedPlaceholders(array $props, array $chrome): void
    {
        if ($this->placeholderScope === null) {
            return;
        }

        // The page's own call url, whose placeholders the page put there.
        $action = ($props['action'] ?? null) === $this->routedCall ? null : $props['action'] ?? null;

        foreach ([$props['url'] ?? null, $action, $chrome['prefill'] ?? null] as $value) {
            if (is_string($value)) {
                $this->placeholderScope->assert($value);
            }
        }
    }

    /**
     * Refuses a deferred container in the schema or slots. Public: the page runs it before a
     * withheld container's follow-up serializes the action.
     */
    public function refuseDeferredContainersInSchema(): void
    {
        foreach ([...$this->componentChildren(), ...$this->slotComponents()] as $component) {
            $component->refuseDeferredContainers('a modal action schema', includeSelf: true);
        }
    }

    /**
     * Refuses a savesForm() action with no form around it, which the renderer draws as a live
     * button that saves nothing. Walked from a page's roots as the page's own walk reaches actions;
     * a form answers for its own, and an action for its modal.
     *
     * @internal
     *
     * @param  list<Component>  $roots
     */
    public static function refuseSaveTriggersOutsideForms(array $roots): void
    {
        self::saveTriggerOutsideForms($roots)?->refuseAsOrphanSaveTrigger();
    }

    /** @internal */
    public function refuseAsOrphanSaveTrigger(): never
    {
        throw new LogicException(sprintf('The action "%s" carries savesForm() and no form around it, so it would save nothing. Put it inside the Form whose saveUsing() it triggers.', $this->reactiveScopeLabel()));
    }

    /**
     * The first savesForm() action with no form around it, or null.
     *
     * @internal
     *
     * @param  list<Component>  $roots
     */
    public static function saveTriggerOutsideForms(array $roots): ?self
    {
        $pending = $roots;

        while (($component = array_shift($pending)) !== null) {
            if ($component instanceof Form) {
                continue;
            }

            if ($component instanceof self) {
                if ($component->savesEnclosingForm()) {
                    return $component;
                }

                continue;
            }

            array_push($pending, ...Form::saveTriggerNeighbours($component));
        }

        return null;
    }

    /**
     * A modal draws outside the form around its action, so a save trigger in it would save
     * nothing; a form inside the modal answers for its own.
     */
    private function refuseSaveTriggersInModal(): void
    {
        $this->walk(function (Component $component): void {
            if (($component instanceof self && $component->savesEnclosingForm()) || ($component instanceof Field && $component->triggersSave())) {
                throw new LogicException(sprintf('The action "%s" draws a save trigger in its modal (savesForm() on an action, or savesOnChange() on a field), and a modal draws outside the form around its action, so the trigger would save nothing. Put the trigger in the form itself.', $this->reactiveScopeLabel()));
            }
        }, Component::STOP_AT_FORM);
    }

    /**
     * A modal posting to a relation manager's store or update route is drawn under the operation
     * that route validates with, as v5 draws a create or edit action's form.
     *
     * @param  array<string, mixed>  $props
     */
    private function modalOperation(array $props): ?Operation
    {
        $method = $props['method'] ?? 'post';

        return $this->hasForm && is_string($props['action'] ?? null)
            ? RelationManager::operationForWrite($props['action'], is_string($method) ? $method : 'post')
            : null;
    }

    /**
     * A confirmation always carries its heading and submit/cancel labels (translatable defaults);
     * a form modal carries only author-set chrome, its heading defaulting to the label in the
     * renderer.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        if ($this->callback !== null && ! $this->callbackIsDefault && ! $this->hasProp('action')) {
            throw new LogicException(sprintf('The action "%s" runs its action() closure on the page\'s call route, and nothing routed it there. Oriel routes it on a page registered with Page::route() or a resource\'s routes(), drawn in the page\'s content or a declared region, an item action only on a repeater or builder of a page form that is not itself inside an item or a modal. Draw it there, or post to a route of your own with action(\'/url\').', $this->reactiveScopeLabel()));
        }

        // A schema closure decides whether there is a form, so it is asked before anything reads that.
        $this->componentChildren();
        $props = parent::resolveProps();

        if (! $this->drawnInNotification && array_key_exists('event', $props)) {
            throw new InvalidArgumentException(sprintf('The action "%s" calls dispatch(), which only a notification runs. On a page, fire a browser event with Effect::event().', $this->reactiveScopeLabel()));
        }

        // A notification's button keeps v5's shape, the url flagged to post, which the
        // notification checks; a page's is drawn as the route form's `action`.
        if ($this->postsToUrl && $this->drawnInNotification) {
            $props = array_key_exists('action', $props)
                ? array_combine(array_map(static fn (string $key): string => $key === 'action' ? 'url' : $key, array_keys($props)), $props)
                : $props;
            $props = [...array_slice($props, 0, (int) array_search('url', array_keys($props), true) + 1), 'postToUrl' => true, ...$props];
        } elseif ($this->postsToUrl) {
            if (array_key_exists('urlInNewTab', $props)) {
                throw new InvalidArgumentException(sprintf('The action "%s" posts with postToUrl(), which posts in the same tab: drop openUrlInNewTab().', $this->reactiveScopeLabel()));
            }

            if (is_string($props['action'] ?? null)) {
                $this->assertPostableUrl($props['action']);
            }
        }

        if ($this->declaredColor !== null && $this->menu?->drawsMenu() === true && ! array_key_exists('color', $props) && ! $this->leftForRowChrome($this->declaredColor) && $this->evaluate($this->declaredColor) === 'primary') {
            $props['color'] = 'primary';
        }

        foreach (['url', 'action'] as $key) {
            if (array_key_exists($key, $props) && ! is_string($props[$key])) {
                throw new InvalidArgumentException(sprintf('The %s() closure of the action "%s" resolved to %s. It is asked for the url while the page draws, not run on click, so return the url as a string and do the work in the route it names.', $key, $this->reactiveScopeLabel(), get_debug_type($props[$key])));
            }
        }

        if ($this->writesState !== null) {
            if ($this->hasForm || $this->isWizard || array_key_exists('url', $props)) {
                throw new InvalidArgumentException(sprintf('The action "%s" writes form state in its action() closure, which runs on the form\'s reactive pass, so it cannot also open a modal form or visit a url.', $this->reactiveScopeLabel()));
            }

            $props['writesState'] = $this->requireReactiveScopeKey();
        }

        // v5 draws an action refused under authorizationTooltip() disabled, the refusal its tooltip.
        if (! $this->authorizationLeftForRow() && $this->isDisabledByAuthorization()) {
            $props['disabled'] = true;
            $tooltip = $this->authorizationTooltipText();

            if (is_string($tooltip) && $tooltip !== '') {
                $props['tooltip'] = $tooltip;
            }
        }

        foreach (['disabled', 'urlInNewTab'] as $flag) {
            if (array_key_exists($flag, $props)) {
                $props[$flag] = (bool) $props[$flag];

                if (! $props[$flag]) {
                    unset($props[$flag]);
                }
            }
        }

        // The page may wire an endpoint onto this schema after schema() runs, so the modal scope
        // is resolved here. A row's modal reading its record is drawn only once the row names it.
        $this->refuseRecordItCannotFetch();
        $this->refuseMountItCannotRun();
        $this->refuseParentReadersInSlots();
        $props = [...$props, ...($this->withholdsChildren() ? $this->withheldProps() : $this->prepareModalScope($this->modalOperation($props)))];

        $this->refuseDeferredContainersInSchema();
        $this->refuseSaveTriggersInModal();

        if ($this->hasForm && ! array_key_exists('action', $props) && ! $this->postsToUrlPerRow()) {
            throw new InvalidArgumentException('An action with a modal form declares the action() it submits to.');
        }

        if ($this->hasForm && is_string($props['action'] ?? null)) {
            $method = $props['method'] ?? 'post';
            $drawn = [...$this->componentChildren(), ...$this->slotComponents()];

            RelationManager::refuseRelationFieldsItCannotSave(
                $props['action'],
                is_string($method) ? $method : 'post',
                Form::relationshipFieldNamesIn($drawn),
                Form::relationshipSaveFieldsIn($drawn),
                self::relationshipRepeaterNamesIn($drawn),
            );
        }

        if (($this->prefill !== null || ($this->keepOpen !== false && $this->submitsModalOf === null)) && ! $this->hasForm) {
            throw new InvalidArgumentException('prefill(), fillForm() and keepOpen() apply only to a form modal, so declare a schema().');
        }

        $props = [...$props, ...$this->argumentProps($props)];

        // A reader refused at mount gets none of the modal, its fill above all.
        $refused = $this->refusedAtMount();
        $chrome = $refused ? [] : $this->resolvedModalChrome();

        // v5's confirmation: headed by the label, the stock question, Confirm and the triangle.
        if ($this->requiresConfirmation && ! $refused) {
            $chrome['heading'] ??= is_string($props['label'] ?? null) ? $props['label'] : $this->chrome('actions.confirm_heading');
            $chrome['description'] ??= $this->chrome('actions.confirm_description');
            $chrome['submitLabel'] ??= $this->chrome('actions.confirm_submit');
            $chrome['cancelLabel'] ??= $this->chrome('actions.confirm_cancel');
            $chrome['icon'] ??= 'triangle-alert';
        }

        $chrome = $refused ? [] : [...$chrome, ...$this->prefillChrome()];

        // A second submit keeps its parent's modal open with `keepsModalOpen`; it has none of its
        // own.
        if ($this->submitsModalOf === null && (bool) $this->evaluate($this->keepOpen)) {
            $chrome['keepOpen'] = true;
        }

        $this->assertModalCapabilitiesHaveAModal(array_key_exists('icon', $chrome));
        $this->assertParentCancellationHasAModal();
        $this->assertWizardOwnsItsFooter();

        $chrome = [...$chrome, ...$this->modalFlags()];

        $chrome = [...$chrome, ...$this->parentActionFlags()];

        if ($this->variant !== null) {
            $props['variant'] = $this->variant;
        }

        if ($this->keyBindings !== []) {
            $props['keyBindings'] = $this->keyBindings;
        }

        $props = [...$props, ...$this->triggerChromeProps($this->variant === 'iconButton')];

        if ($this->variant === 'iconButton' && ! isset($props['icon']) && ! $this->leftForRowChrome($this->icon)) {
            throw new InvalidArgumentException(sprintf('The action "%s" is an iconButton() with no icon(), so it would draw an empty button. Give it an icon(), or drop iconButton().', $this->reactiveScopeLabel()));
        }

        if ((bool) $this->evaluate($this->outlined)) {
            if ($this->variant === 'link') {
                throw new InvalidArgumentException(sprintf('The action "%s" is both link() and outlined(), and a link has no fill to take away. Drop one of them.', $this->reactiveScopeLabel()));
            }

            if ($this->variant === 'iconButton') {
                throw new InvalidArgumentException(sprintf('The action "%s" is both iconButton() and outlined(), and an icon button has no fill to take away. Drop one of them.', $this->reactiveScopeLabel()));
            }

            $props['outlined'] = true;
        }

        $trigger = $this->resolvedExtraAttributes('trigger');

        if ($trigger !== []) {
            $props['extraAttributes'] = (object) $trigger;
        }

        if ($this->badgeColor !== null && $this->badge === null) {
            throw new InvalidArgumentException('badgeColor() colours a badge, and this action has none. Set badge() as well, or drop the colour: a colour with nothing to colour would ship a prop nothing reads.');
        }

        $badge = $this->evaluate($this->badge);

        if ($badge !== null) {
            $props['badge'] = $badge;

            $badgeColor = $this->evaluate($this->badgeColor);

            if ($badgeColor !== null) {
                $props['badgeColor'] = $badgeColor;
            }
        }

        // Ordinary top-level props, not modal chrome: a bulk action carrying neither a form
        // nor a confirmation still wants them
        $this->assertSelectionAccessIsDispatchable();
        $this->assertDeselectionHasASelection();

        if ($this->accessesSelectedRecords) {
            $props['accessesSelectedRecords'] = true;
        }

        if ($this->deselectRecordsAfterCompletion) {
            $props['deselectRecordsAfterCompletion'] = true;
        }

        $this->assertResolvedPlaceholders($props, $chrome);

        if ($chrome !== [] && ! $refused) {
            $props['modal'] = (object) $chrome;
        }

        if ($this->requiresConfirmation) {
            $props['confirm'] = true;
        }

        return $props;
    }

    /**
     * The modal's `prefill` key: true, a url, or the literal data (one wire key holds all three
     * readings, the client discriminates by type). Nothing for a null, false, any other scalar, an
     * empty string or an empty array; a fillForm() closure resolving to a non-array is refused.
     *
     * @return array{prefill?: true|non-empty-string|non-empty-array<array-key, mixed>}
     */
    private function prefillChrome(): array
    {
        if ($this->prefill === null) {
            return [];
        }

        // A row's data is filled in on the round trip that names the row, as its fields' defaults:
        // the table draws the action once for every row, and the answer carries fields alone.
        if ($this->placeholderScope === PlaceholderScope::Row && $this->fillFormReadsRecord()) {
            if (! $this->withholdsChildren()) {
                $this->fillFieldsFrom($this->evaluate($this->prefill));
            }

            return [];
        }

        $prefill = $this->evaluate($this->prefill);

        if ($this->prefillIsData && $prefill !== null && ! is_array($prefill)) {
            throw new InvalidArgumentException(sprintf('The fillForm() closure of the action "%s" resolved to %s. fillForm() takes the data itself; to fetch it from a url, use prefill().', $this->reactiveScopeLabel(), get_debug_type($prefill)));
        }

        // v5 fills the schema, which keeps only its fields' state: no other value rides the node.
        if ($this->prefillIsData && is_array($prefill) && $this->hasForm) {
            $prefill = $this->valuesByFieldName($prefill);

            // With the record at hand an upload is filled as a row's is, so its token names it.
            if ($this->record instanceof Model) {
                foreach ($this->modalFields() as $field) {
                    $name = $field->propValue('name');

                    if ($field instanceof FileUpload && is_string($name) && array_key_exists($name, $prefill)) {
                        $this->fillModalField($field, $prefill[$name]);
                        unset($prefill[$name]);
                    }
                }
            }
        }

        return match (true) {
            $prefill === true,
            is_string($prefill) && $prefill !== '',
            is_array($prefill) && $prefill !== [] => ['prefill' => $prefill],
            default => [],
        };
    }

    private function fillFormReadsRecord(): bool
    {
        return $this->prefillIsData && $this->prefill instanceof Closure && self::asksForRecord($this->prefill);
    }

    /** @return list<Field> */
    private function modalFields(): array
    {
        $fields = [];

        foreach ($this->componentChildren() as $child) {
            foreach ($child->subtreeComponents() as $field) {
                if ($field instanceof Field && is_string($field->propValue('name'))) {
                    $fields[] = $field;
                }
            }
        }

        return $fields;
    }

    /**
     * Each modal field's value from the data, flat by field name: read nested (`settings.color`
     * inside `settings`) or under the dotted key itself. The rest of a JSON column stays behind.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    private function valuesByFieldName(array $data): array
    {
        $values = [];

        foreach ($this->modalFields() as $field) {
            $name = $field->propValue('name');

            if (is_string($name) && Arr::has($data, $name)) {
                $values[$name] = Arr::get($data, $name);
            }
        }

        return $values;
    }

    private function fillFieldsFrom(mixed $data): void
    {
        if (! is_array($data)) {
            throw new InvalidArgumentException(sprintf('The fillForm() closure of the action "%s" resolved to %s. fillForm() takes the data itself; to fetch it from a url, use prefill().', $this->reactiveScopeLabel(), get_debug_type($data)));
        }

        foreach ($this->modalFields() as $field) {
            $name = $field->propValue('name');

            if (is_string($name) && Arr::has($data, $name)) {
                $this->fillModalField($field, Arr::get($data, $name));
            }
        }
    }

    /** The record the modal fills from, so an upload's retained token names it (ADR-0042 amendments, rounds 27 and 28). */
    private function fillModalField(Field $field, mixed $value): void
    {
        if ($field instanceof FileUpload) {
            $field->retainedFor($this->record instanceof Model ? $this->record : null);
        }

        $field->fillDefault(self::enumsAsValues($value));
    }

    #[\Override]
    protected function type(): string
    {
        return 'action';
    }
}
