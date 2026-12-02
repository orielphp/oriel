<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

use InvalidArgumentException;

/**
 * What `CreatedOption` and `UpdatedOption` share: a `{value, label}` pair, the correlation token
 * read off the request, and the flash-append-per-response discipline notifications and effects
 * use. Defined once, so an edit cannot route by a rule a create does not use; each subclass
 * supplies only its flash key, which is also its share key.
 *
 * Two keys rather than one with a mode, because a created pair appends and selects while an
 * updated pair replaces the pair for an existing value and leaves the selection alone.
 */
abstract class OptionResult
{
    /**
     * The request field carrying the client's correlation token. Underscore-prefixed like
     * Laravel's `_token` and `_method`, and never in validated(), since a FormRequest validates
     * the author's fields only. Shared by both message types: whether the select opened a create
     * or an edit modal is the select's business.
     */
    public const string TOKEN_KEY = '_oriel_option_token';

    /**
     * Protected so `make()`'s `new static` reaches it from the final subclasses while nothing
     * outside can; final so a subclass cannot change the signature under `new static` (PHPStan's
     * new.static rule).
     */
    final protected function __construct(
        private readonly string $token,
        private readonly string|int|float $value,
        private readonly string $label,
    ) {}

    abstract protected static function flashKey(): string;

    /**
     * The token is read off the current request, so an author's route never handles it. The value
     * keeps its type, so an integer key matches the option list it joins.
     */
    public static function make(string|int|float $value, string $label): static
    {
        return new static(self::tokenFromRequest(), $value, $label);
    }

    /**
     * Flashes the pair for exactly the next response, appending so two messages in
     * one request both arrive.
     */
    public function send(): void
    {
        $session = session();

        /** @var list<array<string, mixed>> $pending */
        $pending = $session->get(static::flashKey(), []);
        $pending[] = $this->toArray();

        $session->flash(static::flashKey(), $pending);
    }

    /**
     * The pairs flashed for the current response, in send order. This is what the
     * package shares to Inertia.
     *
     * @return list<array<string, mixed>>
     */
    public static function flashed(): array
    {
        /** @var list<array<string, mixed>> $flashed */
        $flashed = session()->get(static::flashKey(), []);

        return $flashed;
    }

    /**
     * The pairs the answer draws, taken out of the session, as Effect::pull() takes the effects.
     *
     * @internal
     *
     * @return list<array<string, mixed>>
     */
    public static function pull(): array
    {
        /** @var list<array<string, mixed>> $pulled */
        $pulled = session()->pull(static::flashKey(), []);

        return $pulled;
    }

    /**
     * The wire payload: the three keys the display contract needs. A fourth can be added when the
     * renderer can draw one.
     *
     * @return array{token: string, value: string|int|float, label: string}
     */
    public function toArray(): array
    {
        return [
            'token' => $this->token,
            'value' => $this->value,
            'label' => $this->label,
        ];
    }

    /**
     * The token, refused loudly when the request carries none: an undeliverable result is a wiring
     * bug (a route reached by something other than a select's createOptionUrl or editOptionUrl),
     * and silently flashing a pair nothing consumes looks green while broken.
     *
     * The token reaches the shared prop of every later response, so it is checked to be a plain
     * correlation token rather than escaped downstream.
     */
    private static function tokenFromRequest(): string
    {
        $token = request()->input(self::TOKEN_KEY);

        if ($token === null) {
            throw new InvalidArgumentException(sprintf('An option result is routed by the correlation token the client sends as "%s", and this request carries none. Send it from a route a select\'s createOptionUrl() or editOptionUrl() submits to.', self::TOKEN_KEY));
        }

        if (! is_string($token) || preg_match('/^[A-Za-z0-9_-]{8,64}$/', $token) !== 1) {
            throw new InvalidArgumentException(sprintf('The "%s" value is not a plain correlation token (8 to 64 characters of A-Z, a-z, 0-9, hyphen or underscore).', self::TOKEN_KEY));
        }

        return $token;
    }
}
