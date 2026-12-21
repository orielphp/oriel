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
     * With a broadcaster configured it also carries `Broadcasting::PROP`, the channel the shell listens on.
     *
     * @return array<string, Closure(): ?array<string, mixed>>
     */
    public static function share(?string $polling = self::DEFAULT_POLLING): array
    {
        return [self::PROP => static function () use ($polling): ?array {
            $user = auth()->user();

            return $user instanceof Model ? self::payload($user, $polling) : null;
        }, ...Broadcasting::share()];
    }

    /**
     * The panel's writes (mark all, clear, close, mark as read or unread, and an action's post) under `$prefix`, named `oriel.notifications.*`. Register them inside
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
            Route::post('/{notification}/actions/{action}', [self::class, 'post'])->whereNumber('action')->name('post');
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

    /**
     * v5's `postToUrl()` on a stored action: the url is read from the reader's own row, never from
     * the request, and must still be on this origin. A 307 keeps the method, the body and the CSRF
     * header, so the target route authorizes the reader's own request. The action's close or read
     * write runs first, as v5's click handler runs before its form submits (ADR-0169 amendment 3).
     */
    public function post(Request $request, string $notification, int $action): RedirectResponse
    {
        $row = Notification::storedFor(self::reader($request))->whereKey($notification)->first();
        // The panel counts the actions it was shared, so the route counts the same list.
        $props = $row === null ? null : data_get(self::followableActions(data_get($row->getAttribute('data'), 'actions')), "actions.{$action}.props");
        $url = is_array($props) ? ($props['url'] ?? null) : null;

        abort_unless($row !== null && is_array($props) && ($props['postToUrl'] ?? false) === true && is_string($url) && Notification::isSameOriginUrl($url, $request->getSchemeAndHttpHost()), 404);

        match (true) {
            ($props['close'] ?? false) === true => $row->delete(),
            ($props['markAsRead'] ?? false) === true => $row->update(['read_at' => now()]),
            ($props['markAsUnread'] ?? false) === true => $row->update(['read_at' => null]),
            default => null,
        };

        return redirect()->to($url, 307);
    }

    private static function markOne(Request $request, string $notification, ?CarbonInterface $readAt): RedirectResponse
    {
        // Existence, not the update's count: MySQL counts only rows the update changed, so marking an unread row unread would 404.
        $row = Notification::storedFor(self::reader($request))->whereKey($notification);
        abort_unless($row->exists(), 404);
        $row->update(['read_at' => $readAt]);

        return back();
    }

    /**
     * What the panel draws for a row: its followable actions, then its followable downloads as the
     * link actions a toast draws, within the toast's Notification::MAX_ACTIONS (a reader table
     * still has every download in the row). A row edited since it was sent keeps only the
     * downloads that still hold a label and a url.
     *
     * @return array{actions?: list<mixed>}
     */
    private static function panelActions(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $own = self::followableActions($data['actions'] ?? null)['actions'] ?? [];
        $downloads = array_values(array_filter(is_array($data['downloads'] ?? null) ? $data['downloads'] : [], static fn (mixed $download): bool => is_array($download) && is_string($download['label'] ?? null) && is_string($download['url'] ?? null)));
        $links = self::followableActions(Notification::downloadNodes($downloads))['actions'] ?? [];
        $kept = [...$own, ...array_slice($links, 0, max(0, Notification::MAX_ACTIONS - count($own)))];

        return $kept === [] ? [] : ['actions' => $kept];
    }

    /**
     * The stored actions the panel may follow: a link on http(s) or a path, a post on this origin.
     * The server wrote them when the notification was sent; a row changed since is read again here.
     *
     * @return array{actions?: list<mixed>}
     */
    private static function followableActions(mixed $actions): array
    {
        if (! is_array($actions)) {
            return [];
        }

        $origin = request()->getSchemeAndHttpHost();
        $kept = array_values(array_filter($actions, static function (mixed $node) use ($origin): bool {
            $props = is_array($node) ? ($node['props'] ?? []) : null;
            $url = is_array($props) ? ($props['url'] ?? null) : null;

            return is_array($props) && match (true) {
                ($props['postToUrl'] ?? false) === true => is_string($url) && Notification::isSameOriginUrl($url, $origin),
                $url === null => true,
                default => is_string($url) && (Notification::isSameOriginUrl($url, $origin) || preg_match('/^https?:\/\/[^\\\\\x00-\x20\x7f]*$/i', $url) === 1),
            };
        }));

        return $kept === [] ? [] : ['actions' => $kept];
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
                ...(is_array($data) ? array_intersect_key($data, array_flip(['title', 'body', 'status', 'icon', 'iconColor'])) : []),
                ...self::panelActions($data),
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
                'post' => route('oriel.notifications.clear', absolute: false).'/{id}/actions/{action}',
            ],
        ];
    }
}
