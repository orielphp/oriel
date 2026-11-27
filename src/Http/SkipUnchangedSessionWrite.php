<?php

declare(strict_types=1);

namespace Oriel\Oriel\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use SessionHandlerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel saves the whole session when a request ends, so a read that loaded it before a
 * concurrent write (a page submit flashing its validation errors) and ended after would write the
 * old copy back over it. A read on a page's routes that changed nothing, in a session that already
 * existed and held nothing flashed, has nothing to save, so its save is dropped (ADR-0163
 * amendment). A request that changed the session, or found a flash it must age, saves as before.
 */
final class SkipUnchangedSessionWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! self::storesNoUrl($request)) {
            return $next($request);
        }

        $session = $request->session();
        $loaded = $session->all();
        $response = $next($request);

        if ($session instanceof Store
            && $session->all() === $loaded
            && $request->cookies->get($session->getName()) === $session->getId()
            && array_diff(array_keys($loaded), ['_token', '_flash']) !== []
            && $session->get('_flash.old', []) === []
            && $session->get('_flash.new', []) === []) {
            $session->setHandler(self::skippingNextWrite($session, $session->getHandler()));
        }

        return $response;
    }

    /**
     * StartSession stores the URL of a full GET visit after this middleware returns, a write this
     * comparison cannot see, so only requests it never stores one for qualify: a partial reload,
     * a non-Inertia XHR and a POST.
     */
    private static function storesNoUrl(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return true;
        }

        return $request->ajax() && ($request->hasHeader('X-Inertia-Partial-Component') || ! $request->hasHeader('X-Inertia'));
    }

    /** Drops the one save at the end of this request and puts the real handler back. */
    private static function skippingNextWrite(Store $session, SessionHandlerInterface $handler): SessionHandlerInterface
    {
        return new readonly class($session, $handler) implements SessionHandlerInterface
        {
            public function __construct(private Store $session, private SessionHandlerInterface $handler) {}

            #[\Override]
            public function write(string $id, string $data): bool
            {
                $this->session->setHandler($this->handler);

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
