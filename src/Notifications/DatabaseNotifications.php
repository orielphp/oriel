<?php

declare(strict_types=1);

namespace Oriel\Oriel\Notifications;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification as LaravelDatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * v5's database notifications slide over (`filament/src/Livewire/DatabaseNotifications.php`) for
 * Oriel's shell: the signed in reader's stored notifications as one shared prop, polled as v5
 * polls them, and the writes its panel makes (mark all as read, clear, close one, mark one as read or unread), each scoped to
 * that reader's own rows through `Notification::storedFor()`.
 */
final class DatabaseNotifications
{
    public const string PROP = 'orielDatabaseNotifications';

    /** v5's `databaseNotificationsPolling()` default, `30s`. */
    public const string DEFAULT_POLLING = '30s';

    /** How many a panel draws, newest first. */
    private const int LIMIT = 50;

    /**
     * Merged into the host's shared props: absent with no signed in reader, so a guest draws no
     * bell. `$polling` is v5's interval string (`'30s'`), or null to poll never.
     *
     * @return array{orielDatabaseNotifications: Closure(): ?array<string, mixed>}
     */
    public static function share(?string $polling = self::DEFAULT_POLLING): array
    {
        return [self::PROP => static function () use ($polling): ?array {
            $user = auth()->user();

            return $user instanceof Model ? self::payload($user, $polling) : null;
        }];
    }

    /**
     * The panel's three writes under `$prefix`, named `oriel.notifications.*`. Register them inside
     * the application's authenticated web group, as the reader is the signed in user.
     */
    public static function routes(string $prefix = 'oriel/notifications'): void
    {
        Route::prefix($prefix)->name('oriel.notifications.')->group(static function (): void {
            Route::post('/mark-all-as-read', [self::class, 'markAllAsRead'])->name('mark-all-as-read');
            Route::delete('/', [self::class, 'clear'])->name('clear');
            Route::delete('/{notification}', [self::class, 'close'])->name('close');
            Route::post('/{notification}/mark-as-read', [self::class, 'markAsRead'])->name('mark-as-read');
            Route::post('/{notification}/mark-as-unread', [self::class, 'markAsUnread'])->name('mark-as-unread');
        });
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        Notification::storedFor(self::reader($request))->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function clear(Request $request): RedirectResponse
    {
        Notification::storedFor(self::reader($request))->delete();

        return back();
    }

    /** v5 deletes a database notification its close button closes. */
    public function close(Request $request, string $notification): RedirectResponse
    {
        abort_unless(Notification::storedFor(self::reader($request))->whereKey($notification)->delete() > 0, 404);

        return back();
    }

    /** v5's `markNotificationAsRead()`, which a stored action's `markAsRead()` reaches. */
    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        return self::markOne($request, $notification, now());
    }

    public function markAsUnread(Request $request, string $notification): RedirectResponse
    {
        return self::markOne($request, $notification, null);
    }

    private static function markOne(Request $request, string $notification, ?CarbonInterface $readAt): RedirectResponse
    {
        // Existence, not the update's count: MySQL counts only rows the update changed, so marking an unread row unread would 404.
        $row = Notification::storedFor(self::reader($request))->whereKey($notification);
        abort_unless($row->exists(), 404);
        $row->update(['read_at' => $readAt]);

        return back();
    }

    private static function reader(Request $request): Model
    {
        $user = $request->user();

        abort_unless($user instanceof Model, 403);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(Model $user, ?string $polling): array
    {
        $query = Notification::storedFor($user);

        $items = (clone $query)->latest()->limit(self::LIMIT)->get()->map(static function (LaravelDatabaseNotification $row): array {
            $data = $row->getAttribute('data');
            $key = $row->getKey();
            $created = $row->getAttribute('created_at');

            return [
                'id' => is_scalar($key) ? (string) $key : '',
                ...(is_array($data) ? array_intersect_key($data, array_flip(['title', 'body', 'status', 'icon', 'iconColor', 'actions'])) : []),
                ...($row->getAttribute('read_at') === null ? ['unread' => true] : []),
                'date' => $created instanceof \DateTimeInterface ? Carbon::instance($created)->diffForHumans() : '',
            ];
        })->all();

        return [
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'notifications' => $items,
            ...($polling === null ? [] : ['polling' => $polling]),
            'urls' => [
                'markAllAsRead' => route('oriel.notifications.mark-all-as-read', absolute: false),
                'clear' => route('oriel.notifications.clear', absolute: false),
                'close' => route('oriel.notifications.clear', absolute: false).'/{id}',
                'markAsRead' => route('oriel.notifications.clear', absolute: false).'/{id}/mark-as-read',
                'markAsUnread' => route('oriel.notifications.clear', absolute: false).'/{id}/mark-as-unread',
            ],
        ];
    }
}
