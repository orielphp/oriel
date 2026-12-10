<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Illuminate\Contracts\View\View;
use Illuminate\Testing\TestResponse;
use Oriel\Oriel\Notifications\Notification;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;

/**
 * `assertNotified()` and `assertNotNotified()` on a TestResponse, registered by the service
 * provider. A notification is flashed to the session and drawn from the next response's shared
 * `oriel.notifications` prop, so a redirect carries it in the session and an Inertia page response
 * in its props.
 */
final class NotificationAssertions
{
    /**
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    public static function assertNotified(TestResponse $response, string|Notification|null $notification = null): TestResponse
    {
        Assert::assertTrue(
            self::matches($response, $notification),
            self::describe($notification, 'was not sent', self::sent($response)),
        );

        return $response;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return TestResponse<Response>
     */
    public static function assertNotNotified(TestResponse $response, string|Notification|null $notification = null): TestResponse
    {
        Assert::assertFalse(
            self::matches($response, $notification),
            self::describe($notification, 'was sent', self::sent($response)),
        );

        return $response;
    }

    /** @param  TestResponse<Response>  $response */
    private static function matches(TestResponse $response, string|Notification|null $notification): bool
    {
        $sent = self::sent($response);

        return match (true) {
            $notification === null => $sent !== [],
            is_string($notification) => array_any($sent, static fn (array $sentOne): bool => ($sentOne['title'] ?? null) === $notification),
            // The id is random per notification, so it is no part of the comparison.
            default => array_any($sent, static fn (array $sentOne): bool => array_diff_key($sentOne, ['id' => 1]) == array_diff_key($notification->toArray(), ['id' => 1])),
        };
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    private static function sent(TestResponse $response): array
    {
        $page = $response->headers->has('X-Inertia') ? $response->json() : ($response->original instanceof View ? $response->original->getData()['page'] ?? null : null);
        $props = is_array($page) ? data_get($page, 'props.oriel.notifications') : null;

        /** @var list<array<string, mixed>> $notifications */
        $notifications = is_array($props) ? $props : Notification::flashed();

        return $notifications;
    }

    /** @param  list<array<string, mixed>>  $sent */
    private static function describe(string|Notification|null $notification, string $what, array $sent): string
    {
        $subject = match (true) {
            $notification === null => 'a notification',
            is_string($notification) => sprintf('a notification titled "%s"', $notification),
            default => 'the given notification',
        };

        return sprintf('Failed asserting that %s %s. Sent titles: [%s].', $subject, $what, implode(', ', array_map(static fn (array $one): string => is_string($one['title'] ?? null) ? $one['title'] : '', $sent)));
    }
}
