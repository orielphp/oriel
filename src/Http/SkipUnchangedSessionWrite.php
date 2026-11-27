<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\CacheBasedSessionHandler;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\FileSessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Support\Header;
use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a background read neutral to the session (ADR-0163 amendment 3). Laravel saves the whole
 * session when a request ends and ages its flash on that save, so a read nobody asked for (a
 * deferred region, a lazy widget, a scope reload, a poll, a JSON read) loading beside a write
 * either wrote its old copy back over the write or aged the write's flash before the page visit
 * that shows it arrived. A background read is held off the flash for its whole run: nothing
 * flashed is in its answer, and the flash stays pending for the next visit. If it changed nothing
 * its save is dropped and the stored session's lifetime extended without rewriting it; if it
 * wrote, it saves with the held flash put back. Every other request saves as Laravel's does.
 */
final class SkipUnchangedSessionWrite
{
    /**
     * Sent by the renderer on every Inertia visit: `1` on the reads nobody asked for (Inertia's own
     * deferred and visible loads, follow-ups, polls, region refreshes), `0` on the reader's own.
     */
    public const string BACKGROUND_HEADER = 'X-Oriel-Background';

    private const string GUARDED = 'oriel.session_guarded';

    private const string HELD = 'oriel.session_held';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $request->attributes->set(self::GUARDED, true);

        if ($request->isMethod('GET') && $request->ajax() && (! $request->hasHeader(Header::INERTIA) || $request->header(self::BACKGROUND_HEADER) === '1')) {
            self::holdFlash($request);
        }

        $response = $next($request);
        /** @var array{keys: list<string>, values: array<string, mixed>, loaded: array<string, mixed>}|null $held */
        $held = $request->attributes->get(self::HELD);
        $session = $request->session();

        if ($held === null || ! $session instanceof Store) {
            return $response;
        }

        if ($session->all() === $held['loaded']
            && $request->cookies->get($session->getName()) === $session->getId()
            && array_diff(array_keys($held['loaded']), ['_token', '_flash']) !== []) {
            $session->setHandler(self::touchingNextWrite($session, $session->getHandler()));
        } else {
            self::restoreFlash($session, $held);
        }

        return $response;
    }

    /**
     * Takes the flash out of a background read's session until it ends. `Page` calls it for an
     * unmarked Inertia partial asking only for deferred regions, from a client that does not mark
     * its reads. A route without this middleware keeps its flash, since nothing would put it back.
     */
    public static function holdFlash(Request $request): void
    {
        if ($request->attributes->get(self::GUARDED) !== true || $request->attributes->has(self::HELD) || ! ($session = $request->session()) instanceof Store) {
            return;
        }

        $keys = self::flashedKeys($session, 'old', 'new');
        $values = [];

        foreach ($keys as $key) {
            if ($session->has($key)) {
                $values[$key] = $session->get($key);
            }
        }

        $session->forget($keys);
        $session->put('_flash', ['old' => [], 'new' => []]);

        // Inertia's middleware resolved the errors before this route ran; resolved now, they are none.
        if (Inertia::getShared('errors') !== null) {
            Inertia::share('errors', Inertia::always((object) []));
        }
        $request->attributes->set(self::HELD, ['keys' => $keys, 'values' => $values, 'loaded' => $session->all()]);
    }

    /**
     * The read wrote, so it saves; the held flash goes back as new, so the save's ageing leaves it
     * pending for the next visit as the read found it.
     *
     * @param  array{keys: list<string>, values: array<string, mixed>}  $held
     */
    private static function restoreFlash(Store $session, array $held): void
    {
        foreach ($held['values'] as $key => $value) {
            if (! $session->has($key)) {
                $session->put($key, $value);
            }
        }

        $session->put('_flash.new', array_values(array_unique([...$held['keys'], ...self::flashedKeys($session, 'new')])));
    }

    /** @return list<string> */
    private static function flashedKeys(Store $session, string ...$ages): array
    {
        $keys = [];

        foreach ($ages as $age) {
            $listed = $session->get('_flash.'.$age, []);
            $keys = [...$keys, ...array_filter(is_array($listed) ? $listed : [], is_string(...))];
        }

        return array_values(array_unique($keys));
    }

    /** Swaps the one save at the end of this request for a touch of the stored session, then puts the real handler back. */
    private static function touchingNextWrite(Store $session, SessionHandlerInterface $handler): SessionHandlerInterface
    {
        return new readonly class($session, $handler) implements SessionHandlerInterface
        {
            public function __construct(private Store $session, private SessionHandlerInterface $handler) {}

            #[\Override]
            public function write(string $id, string $data): bool
            {
                $this->session->setHandler($this->handler);
                $path = config()->string('session.files').'/'.$id;
                $connection = config('session.connection');

                // Each extends the lifetime its driver checks on read without touching the payload.
                // The cookie driver cannot (its payload is the cookie), nor a cache below Laravel 13.
                match (true) {
                    $this->handler instanceof FileSessionHandler => is_file($path) && touch($path),
                    $this->handler instanceof DatabaseSessionHandler => DB::connection(is_string($connection) ? $connection : null)
                        ->table(config()->string('session.table'))->where('id', $id)->update(['last_activity' => time()]),
                    // Cache::touch() arrived in Laravel 13; the floor is 12.
                    $this->handler instanceof CacheBasedSessionHandler && method_exists($this->handler->getCache(), 'touch') => $this->handler->getCache()->touch($id, config()->integer('session.lifetime') * 60), // @phpstan-ignore function.alreadyNarrowedType
                    default => null,
                };

                return true;
            }

            #[\Override]
            public function open(string $path, string $name): bool
            {
                return $this->handler->open($path, $name);
            }

            #[\Override]
            public function close(): bool
            {
                return $this->handler->close();
            }

            #[\Override]
            public function read(string $id): string|false
            {
                return $this->handler->read($id);
            }

            #[\Override]
            public function destroy(string $id): bool
            {
                return $this->handler->destroy($id);
            }

            #[\Override]
            public function gc(int $max_lifetime): int|false
            {
                return $this->handler->gc($max_lifetime);
            }
        };
    }
}
