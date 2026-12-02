<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use BackedEnum;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Oriel\Oriel\Support\RequestMemo;
use UnitEnum;
use WeakMap;

/**
 * v5's `Filament\Actions\Concerns\CanBeAuthorized` (`actions/src/Concerns/CanBeAuthorized.php`):
 * `authorize()` and `authorizeAny()` (a Gate ability or a list of them, with the action's record
 * put first in the arguments, or a closure answering a bool or a Response), else the page's
 * `getDefaultActionAuthorizationResponse()`. A refused action is hidden, or with
 * `authorizationTooltip()` drawn disabled with the refusal's message as its tooltip, or with
 * `authorizationNotification()` drawn and answering its call with the message as a danger toast.
 * The call route asks it again before anything runs (ADR-0170).
 */
trait CanBeAuthorized
{
    /** @var array{type: 'all'|'any', abilities: list<string>, arguments: array<mixed>}|Closure|bool|null */
    private array|Closure|bool|null $authorization = null;

    private string|Closure|null $authorizationMessage = null;

    private bool|Closure $hasAuthorizationTooltip = false;

    private bool|Closure $hasAuthorizationNotification = false;

    /** The page's `getDefaultActionAuthorizationResponse()`, bound as the page prepares its scope. */
    private ?Closure $defaultAuthorization = null;

    /**
     * The page's answer for the record it was asked about. An action lives for one request, built
     * by its page for the reader, so the answer is never shared beyond them.
     *
     * @var array{0: object|array<string, mixed>|null, 1: Response}|null
     */
    private ?array $defaultAuthorizationAnswer = null;

    /**
     * The Gate's answer for the last subject asked, per request and reader. One row is asked three
     * to five times in a row (visibility, disabled, tooltip), so one slot holds it; a table or an
     * action can outlive its request, so the request and the user are part of the key.
     *
     * @var WeakMap<Request, array{0: Authenticatable|null, 1: array{0: mixed, 1: array<string, mixed>|null}, 2: Response}>|null
     */
    private ?WeakMap $explicitAuthorizationAnswers = null;

    /** Set by the call route, which asks authorization apart from visibility and answers 403. */
    private bool $authorizationAskedApart = false;

    /**
     * @param  string|UnitEnum|array<string|UnitEnum>|Closure|bool  $abilities
     * @param  Model|class-string|array<mixed>|null  $arguments
     */
    public function authorize(mixed $abilities, Model|string|array|null $arguments = null): static
    {
        $this->authorization = is_string($abilities) || $abilities instanceof UnitEnum || is_array($abilities)
            ? ['type' => 'all', 'abilities' => self::abilityNames($abilities), 'arguments' => Arr::wrap($arguments)]
            : $abilities;
        $this->explicitAuthorizationAnswers = null;

        return $this;
    }

    /**
     * @param  string|UnitEnum|array<string|UnitEnum>  $abilities
     * @param  Model|array<mixed>|null  $arguments
     */
    public function authorizeAny(string|UnitEnum|array $abilities, Model|array|null $arguments = null): static
    {
        $this->authorization = ['type' => 'any', 'abilities' => self::abilityNames($abilities), 'arguments' => Arr::wrap($arguments)];
        $this->explicitAuthorizationAnswers = null;

        return $this;
    }

    public function authorizationMessage(string|Closure|null $message): static
    {
        $this->authorizationMessage = $message;

        return $this;
    }

    public function authorizationTooltip(bool|Closure $condition = true): static
    {
        $this->hasAuthorizationTooltip = $condition;

        return $this;
    }

    public function authorizationNotification(bool|Closure $condition = true): static
    {
        $this->hasAuthorizationNotification = $condition;

        return $this;
    }

    public function hasAuthorizationTooltip(): bool
    {
        return (bool) $this->evaluate($this->hasAuthorizationTooltip);
    }

    public function hasAuthorizationNotification(): bool
    {
        return (bool) $this->evaluate($this->hasAuthorizationNotification);
    }

    public function getAuthorizationMessage(): ?string
    {
        $message = $this->evaluate($this->authorizationMessage);

        return is_string($message) ? $message : null;
    }

    public function isAuthorized(): bool
    {
        return $this->getAuthorizationResponse()->allowed();
    }

    public function getAuthorizationResponse(): Response
    {
        if ($this->authorization === null) {
            if ($this->defaultAuthorization === null) {
                return Response::allow();
            }

            $record = $this->getRecord();

            if ($this->defaultAuthorizationAnswer === null || $this->defaultAuthorizationAnswer[0] !== $record) {
                $response = ($this->defaultAuthorization)($this);
                $this->defaultAuthorizationAnswer = [$record, $response instanceof Response ? $response : Response::allow()];
            }

            return $this->defaultAuthorizationAnswer[1];
        }

        if (! is_array($this->authorization)) {
            $response = $this->evaluate($this->authorization);

            return match (true) {
                $response instanceof Response => $response,
                (bool) $response => Response::allow(),
                default => Response::deny(),
            };
        }

        // v5's parseAuthorizationArguments(): the record first, else the model class.
        $subject = $this->getRecord() ?? $this->getModel();
        $request = request();
        $user = Auth::user();
        $this->explicitAuthorizationAnswers ??= new WeakMap;
        $answer = $this->explicitAuthorizationAnswers[$request] ?? null;

        $asked = RequestMemo::subject($subject);

        if ($answer !== null && $answer[0] === $user && $answer[1] === $asked) {
            return $answer[2];
        }

        $response = $this->askGate($subject);
        $this->explicitAuthorizationAnswers[$request] = [$user, $asked, $response];

        return $response;
    }

    private function askGate(mixed $subject): Response
    {
        /** @var array{type: 'all'|'any', abilities: list<string>, arguments: array<mixed>} $authorization */
        $authorization = $this->authorization;
        $arguments = $subject === null ? $authorization['arguments'] : [$subject, ...$authorization['arguments']];

        foreach ($authorization['abilities'] as $ability) {
            $response = Gate::inspect($ability, $arguments);

            if ($authorization['type'] === 'any' && $response->allowed()) {
                return $response;
            }

            if ($authorization['type'] === 'all' && $response->denied()) {
                return $response;
            }
        }

        return $authorization['type'] === 'any' && $authorization['abilities'] !== [] ? Response::deny() : Response::allow();
    }

    /** The refusal with `authorizationMessage()` over the policy's own; one with neither is refused. */
    public function getAuthorizationResponseWithMessage(): Response
    {
        $response = $this->getAuthorizationResponse();

        if ($response->allowed()) {
            return $response;
        }

        $message = $this->getAuthorizationMessage();

        if (filled($message)) {
            return Response::deny($message, $response->code());
        }

        if (blank($response->message())) {
            throw new LogicException('An authorization was denied without a message.');
        }

        return $response;
    }

    /**
     * The refusal, with its message, of an action authorizationNotification() keeps drawn and
     * enabled for a reader its authorization refuses; null otherwise. v5 refuses such an action
     * at mount with this as a toast (`InteractsWithActions.php:179-185`), so every route that picks
     * an action as visible and enabled asks this too.
     */
    public function refusedUnderNotification(): ?Response
    {
        if (! $this->hasAuthorizationNotification() || $this->isAuthorized()) {
            return null;
        }

        return $this->getAuthorizationResponseWithMessage();
    }

    /** v5's: hidden when refused, unless a tooltip or a notification explains a refusal carrying a message. */
    public function isAuthorizedOrNotHiddenWhenUnauthorized(): bool
    {
        if (! $this->hasAuthorizationTooltip() && ! $this->hasAuthorizationNotification()) {
            return $this->isAuthorized();
        }

        $response = $this->getAuthorizationResponse();

        return $response->allowed() || filled($response->message()) || filled($this->getAuthorizationMessage());
    }

    /** v5's: disabled when refused only under authorizationTooltip(); a notification keeps it enabled. */
    protected function isDisabledByAuthorization(): bool
    {
        return ! $this->authorizationAskedApart && ! $this->hasAuthorizationNotification() && $this->hasAuthorizationTooltip() && ! $this->isAuthorized();
    }

    /** The refusal's message as the tooltip under authorizationTooltip(), as v5's `getTooltip()`. */
    protected function authorizationTooltipText(): ?string
    {
        if (! $this->hasAuthorizationTooltip()) {
            return null;
        }

        $response = $this->getAuthorizationResponseWithMessage();

        return $response->denied() ? $response->message() : null;
    }

    /**
     * Binds the page's `getDefaultActionAuthorizationResponse()`. Public because the caller is the
     * Page.
     *
     * @internal
     *
     * @param  Closure(self): ?Response  $resolver
     */
    public function defaultAuthorizationUsing(Closure $resolver): static
    {
        $this->defaultAuthorization = $resolver;
        $this->defaultAuthorizationAnswer = null;

        return $this;
    }

    /** @internal */
    public function askAuthorizationApart(): static
    {
        $this->authorizationAskedApart = true;

        return $this;
    }

    /** Whether anything is asked: authorize() or a page default. */
    public function asksAuthorization(): bool
    {
        return $this->authorization !== null || $this->defaultAuthorization !== null;
    }

    /**
     * @param  string|UnitEnum|array<string|UnitEnum>  $abilities
     * @return list<string>
     */
    private static function abilityNames(string|UnitEnum|array $abilities): array
    {
        return array_values(array_map(static fn (string|UnitEnum $ability): string => match (true) {
            $ability instanceof BackedEnum => (string) $ability->value,
            $ability instanceof UnitEnum => $ability->name,
            default => $ability,
        }, Arr::wrap($abilities)));
    }
}
