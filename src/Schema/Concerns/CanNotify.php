<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Auth\Access\Response;
use Oriel\Oriel\Notifications\Notification;

/**
 * v5's success and failure notifications (`Filament\Actions\Concerns\CanNotify`), sent after an
 * action Oriel calls (ADR-0170). A title left unset sends nothing; `successNotification(null)`
 * turns the toast off, a closure receives the built `$notification` and may return another.
 */
trait CanNotify
{
    private Notification|Closure|null $successNotification = null;

    private bool $isSuccessNotificationDisabled = false;

    private Notification|Closure|null $failureNotification = null;

    private bool $isFailureNotificationDisabled = false;

    private string|Closure|null $successNotificationTitle = null;

    /** True until an author calls a success setter: a preset's own title is not the author's choice. */
    private bool $successNotificationIsDefault = true;

    private string|Closure|null $failureNotificationTitle = null;

    private string|Closure|null $failureNotificationBody = null;

    private Notification|Closure|null $unauthorizedNotification = null;

    private bool $isUnauthorizedNotificationDisabled = false;

    private string|Closure|null $unauthorizedNotificationTitle = null;

    private Notification|Closure|null $rateLimitedNotification = null;

    private bool $isRateLimitedNotificationDisabled = false;

    private string|Closure|null $rateLimitedNotificationTitle = null;

    public function successNotification(Notification|Closure|null $notification): static
    {
        $this->successNotification = $notification;
        $this->isSuccessNotificationDisabled = $notification === null;
        $this->successNotificationIsDefault = false;

        return $this;
    }

    public function successNotificationTitle(string|Closure|null $title): static
    {
        $this->successNotificationTitle = $title;
        $this->successNotificationIsDefault = false;

        return $this;
    }

    /**
     * Whether the author set the success toast, by title, notification or turning it off. A
     * preset's default title is not the author's, so a write that has its own fixed toast keeps it
     * unless this is true.
     *
     * @internal
     */
    public function hasAuthoredSuccessNotification(): bool
    {
        return ! $this->successNotificationIsDefault;
    }

    public function failureNotification(Notification|Closure|null $notification): static
    {
        $this->failureNotification = $notification;
        $this->isFailureNotificationDisabled = $notification === null;

        return $this;
    }

    public function failureNotificationTitle(string|Closure|null $title): static
    {
        $this->failureNotificationTitle = $title;

        return $this;
    }

    public function failureNotificationBody(string|Closure|null $body): static
    {
        $this->failureNotificationBody = $body;

        return $this;
    }

    /** @param  array<string, mixed>  $named */
    public function sendSuccessNotification(array $named = []): static
    {
        if ($this->isSuccessNotificationDisabled) {
            return $this;
        }

        $title = $this->evaluate($this->successNotificationTitle, $named);
        $notification = Notification::make()->success()->title(is_string($title) ? $title : null);

        return $this->sendNotification($this->successNotification, $notification, $named);
    }

    /** @param  array<string, mixed>  $named */
    public function sendFailureNotification(array $named = []): static
    {
        if ($this->isFailureNotificationDisabled) {
            return $this;
        }

        $named = [...$this->failureNotificationNamed(), ...$named];
        $title = $this->evaluate($this->failureNotificationTitle, $named);
        $body = $this->evaluate($this->failureNotificationBody, $named) ?? $this->defaultFailureNotificationBody();
        // v5's: a warning when part of the selection succeeded, else danger.
        $notification = (($named['successCount'] ?? 0) > 0 ? Notification::make()->warning() : Notification::make()->danger())->persistent()
            ->title(is_string($title) ? $title : null)
            ->body(is_string($body) ? $body : null);

        return $this->sendNotification($this->failureNotification, $notification, $named);
    }

    /**
     * What a failure title or body closure receives beside the call's own values.
     *
     * @return array<string, mixed>
     */
    protected function failureNotificationNamed(): array
    {
        return [];
    }

    /** The body a failure notification carries when none is declared. */
    protected function defaultFailureNotificationBody(): ?string
    {
        return null;
    }

    public function unauthorizedNotification(Notification|Closure|null $notification): static
    {
        $this->unauthorizedNotification = $notification;
        $this->isUnauthorizedNotificationDisabled = $notification === null;

        return $this;
    }

    public function unauthorizedNotificationTitle(string|Closure|null $title): static
    {
        $this->unauthorizedNotificationTitle = $title;

        return $this;
    }

    /** v5's: a persistent danger toast titled with the refusal's message, under authorizationNotification(). */
    public function sendUnauthorizedNotification(Response $response): static
    {
        if ($this->isUnauthorizedNotificationDisabled) {
            return $this;
        }

        $title = $this->evaluate($this->unauthorizedNotificationTitle, ['response' => $response]);
        $notification = Notification::make()->danger()->persistent()->title(is_string($title) ? $title : $response->message());

        return $this->sendNotification($this->unauthorizedNotification, $notification, ['response' => $response]);
    }

    public function rateLimitedNotification(Notification|Closure|null $notification): static
    {
        $this->rateLimitedNotification = $notification;
        $this->isRateLimitedNotificationDisabled = $notification === null;

        return $this;
    }

    public function rateLimitedNotificationTitle(string|Closure|null $title): static
    {
        $this->rateLimitedNotificationTitle = $title;

        return $this;
    }

    /** v5's "Too many attempts" toast, given `$seconds` and `$minutes` until the next attempt. */
    public function sendRateLimitedNotification(int $seconds): static
    {
        if ($this->isRateLimitedNotificationDisabled) {
            return $this;
        }

        $named = ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)];
        $title = $this->evaluate($this->rateLimitedNotificationTitle, $named);
        $notification = Notification::make()->danger()
            ->title(is_string($title) ? $title : self::chrome('notifications.throttled_title', $named))
            ->body(self::chrome('notifications.throttled_body', $named));

        return $this->sendNotification($this->rateLimitedNotification, $notification, $named);
    }

    /** @param  array<string, mixed>  $named */
    private function sendNotification(Notification|Closure|null $custom, Notification $notification, array $named): static
    {
        $resolved = $this->evaluate($custom, [...$named, 'notification' => $notification]) ?? $notification;

        if ($resolved instanceof Notification && filled($resolved->getTitle())) {
            $resolved->send();
        }

        return $this;
    }
}
