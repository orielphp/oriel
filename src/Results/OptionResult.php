<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

use InvalidArgumentException;

/**
 * The half `CreatedOption` and `UpdatedOption` genuinely share (ADR-0053 D2): a
 * `{value, label}` pair, the correlation token read off the request, and the
 * flash-append-per-response discipline notifications and effects also use.
 *
 * Extracted rather than duplicated, and the extraction is what makes the two
 * message types ONE channel rather than a channel and a lookalike: the token
 * routing, the shape guard and the refusal are defined once, so an edit cannot
 * drift into routing by a rule a create does not use. What each subclass supplies
 * is its own flash key, which is also its own share key, and that is the entire
 * difference between them.
 *
 * WHY TWO KEYS RATHER THAN ONE WITH A MODE. A created pair APPENDS to the option
 * list and selects; an updated pair REPLACES the pair for a value already there
 * and leaves the selection alone. Those are different instructions to the field,
 * and a payload under a key that says `createdOptions` while meaning "updated"
 * reads wrong permanently. The shipped `createdOptions` payload is therefore
 * byte-identical to what ADR-0046 defined.
 */
abstract class OptionResult
{
    /**
     * The request field carrying the client's correlation token. Underscore
     * prefixed like Laravel's own `_token` and `_method` so it reads as framework
     * plumbing, and excluded from validated() by construction: a FormRequest
     * validates the author's fields and never this one.
     *
     * Shared by both message types deliberately: one select minted the token, and
     * whether it opened a create modal or an edit modal is the select's business
     * rather than the route's.
     */
    public const string TOKEN_KEY = '_oriel_option_token';

    /**
     * Not public and not private: `make()` calls `new static`, so the two final
     * subclasses need to be able to reach it while nothing outside can. FINAL so
     * that `new static` is safe rather than a signature a subclass could change
     * under it, which is what PHPStan's new.static rule asks for.
     */
    final protected function __construct(
        private readonly string $token,
        private readonly string|int|float $value,
        private readonly string $label,
    ) {}

    /** The session key this message type flashes under, which is also its share key. */
    abstract protected static function flashKey(): string;

    /**
     * The pair, correlated with the select that asked for it. The token is read off
     * the current request rather than passed, so an author's route never handles
     * it.
     *
     * The value keeps its own type (ADR-0006), so an integer key stays an integer
     * and matches the option list it is about to join or replace within.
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
     * The wire payload, and deliberately nothing more. A descriptor for an
     * icon-bearing or thumbnailed select has no consumer in the renderer, so the
     * shape stays the three keys the display contract needs and admits a fourth
     * additively when something can render one.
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
     * The token, refused loudly when the request carries none. An undeliverable
     * option result is a wiring bug (a route reached by something other than a
     * select's createOptionUrl or editOptionUrl), not a condition to swallow:
     * silently flashing a pair nothing can consume is how a feature ships looking
     * green.
     *
     * The shape guard is the second half. The token reaches the shared prop of
     * every subsequent response, so it is checked to be a plain correlation token
     * rather than escaped downstream, the same posture the ordering vocabulary
     * takes with an identifier (ADR-0045 O1).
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
