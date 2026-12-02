<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

/** One flash channel of the session: payloads sent in a request stack in order and arrive on the next response. */
final class FlashChannel
{
    /** @param  array<string, mixed>  $payload */
    public static function append(string $key, array $payload): void
    {
        $session = session();

        /** @var list<array<string, mixed>> $pending */
        $pending = $session->get($key, []);
        $pending[] = $payload;

        $session->flash($key, $pending);
    }

    /** @return list<array<string, mixed>> */
    public static function read(string $key): array
    {
        /** @var list<array<string, mixed>> $flashed */
        $flashed = session()->get($key, []);

        return $flashed;
    }
}
