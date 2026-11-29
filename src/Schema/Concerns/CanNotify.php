<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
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

    private string|Closure|null $failureNotificationTitle = null;

    private string|Closure|null $failureNotificationBody = null;

    public function successNotification(Notification|Closure|null $notification): static
    {
        $this->successNotification = $notification;
        $this->isSuccessNotificationDisabled = $notification === null;

        return $this;
    }

    public function successNotificationTitle(string|Closure|null $title): static
    {
        $this->successNotificationTitle = $title;

        return $this;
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

        $title = $this->evaluate($this->failureNotificationTitle, $named);
        $body = $this->evaluate($this->failureNotificationBody, $named);
        $notification = Notification::make()->danger()->persistent()
            ->title(is_string($title) ? $title : null)
            ->body(is_string($body) ? $body : null);

        return $this->sendNotification($this->failureNotification, $notification, $named);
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
