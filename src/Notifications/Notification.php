<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Oriel\Oriel\Schema\Concerns\Configurable;

/**
 * A transient status notification raised while handling a request and shown as
 * a toast on the client (ADR-0007). It is not a schema node: send() appends it
 * to a flashed session channel that the package auto-shares to Inertia, and the
 * client renders each one once.
 *
 * It shares the schema components' global configuration mechanism (ADR-0013),
 * so an application can register a default status or duration once at boot.
 */
final class Notification
{
    use Configurable;

    public const string FLASH_KEY = 'oriel::notifications';

    private ?string $id = null;

    private string $title = '';

    private ?string $body = null;

    private ?string $status = null;

    private ?int $duration = null;

    private function __construct() {}

    public static function make(): self
    {
        $notification = new self;
        $notification->configure();

        return $notification;
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function body(?string $body): self
    {
        $this->body = $body;

        return $this;
    }

    public function duration(?int $duration): self
    {
        $this->duration = $duration;

        return $this;
    }

    public function success(): self
    {
        return $this->status('success');
    }

    public function warning(): self
    {
        return $this->status('warning');
    }

    public function danger(): self
    {
        return $this->status('danger');
    }

    public function info(): self
    {
        return $this->status('info');
    }

    /**
     * Raises the notification: appends its payload to the flashed channel so
     * several notifications sent in one request stack in order. Flash is
     * one-shot, so it is delivered on exactly the next response.
     */
    public function send(): void
    {
        $session = session();

        /** @var list<array<string, mixed>> $pending */
        $pending = $session->get(self::FLASH_KEY, []);
        $pending[] = $this->toArray();

        $session->flash(self::FLASH_KEY, $pending);
    }

    /**
     * The notifications flashed for the current response, in send order. Empty
     * when none were sent. This is what the package shares to Inertia.
     *
     * @return list<array<string, mixed>>
     */
    public static function flashed(): array
    {
        /** @var list<array<string, mixed>> $flashed */
        $flashed = session()->get(self::FLASH_KEY, []);

        return $flashed;
    }

    /**
     * The wire payload. id and title are always present; body, status, and
     * duration are omitted when unset, per canonical minimisation. The id is
     * assigned once on first serialization so it stays stable.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $this->id ??= bin2hex(random_bytes(16));

        $payload = [
            'id' => $this->id,
            'title' => $this->title,
        ];

        if ($this->body !== null) {
            $payload['body'] = $this->body;
        }

        if ($this->status !== null) {
            $payload['status'] = $this->status;
        }

        if ($this->duration !== null) {
            $payload['duration'] = $this->duration;
        }

        return $payload;
    }

    private function status(string $status): self
    {
        $this->status = $status;

        return $this;
    }
}
