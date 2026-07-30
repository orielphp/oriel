<?php

declare(strict_types=1);

namespace Oriel\Oriel\Results;

use InvalidArgumentException;

/**
 * A record created in a nested modal, routed back to the ONE select that asked
 * for it (ADR-0046). The third member of the scoped result prop family, and the
 * first that is scoped to a field rather than to the page or to a table.
 *
 * WHY A TOKEN RATHER THAN A FIELD NAME. The client mints a correlation token
 * when it opens the create modal, carries it in the create request, and this
 * helper echoes it back in the flashed payload, so the select that opened the
 * modal is the only one that can consume the result. Field names are not unique
 * on a page: a parent form and a stacked modal form can both own a `team_id`,
 * and two forms on one page routinely do. Addressing by name would have needed
 * a page-wide notion of form identity that nothing in the protocol has, and a
 * token needs none.
 *
 * WHY IT IS NOT AN EFFECT. An effect (ADR-0018 D1) is page-global: the modal
 * host consumes every one of them, whichever component they concern. A created
 * pair concerns exactly one field, and the survivor prop's own record already
 * refused the shared bag for the same reason at table scope (ADR-0026 D4
 * amendment). So this rides its own namespaced key inside the `oriel` bag,
 * never an entry in the page-global effects list.
 *
 * The pair IS the display contract: {value, label} is precisely what ADR-0031's
 * selectedOptions guarantee already consumes, so a created option renders its
 * label on arrival with no fetch. Filament v5 cannot do that (verified at
 * v5.7.4): with no response body to carry a label, it dispatches a scoped
 * browser event whose listener fires a second RPC to re-read the label from the
 * still-alive Livewire component.
 */
final class CreatedOption
{
    public const string FLASH_KEY = 'oriel::created-options';

    /**
     * The request field carrying the client's correlation token. Underscore
     * prefixed like Laravel's own `_token` and `_method` so it reads as
     * framework plumbing, and excluded from validated() by construction: a
     * FormRequest validates the author's fields and never this one.
     */
    public const string TOKEN_KEY = '_oriel_option_token';

    private function __construct(
        private readonly string $token,
        private readonly string|int|float $value,
        private readonly string $label,
    ) {}

    /**
     * The created pair, correlated with the select that asked for it. The token
     * is read off the current request rather than passed, so an author's route
     * is one line and never handles it:
     *
     *     $team = Team::create($request->validated());
     *
     *     CreatedOption::make($team->getKey(), $team->name)->send();
     *
     *     return back();
     *
     * The value keeps its own type (ADR-0006), so an integer key stays an
     * integer and matches the option list it is about to join.
     */
    public static function make(string|int|float $value, string $label): self
    {
        return new self(self::tokenFromRequest(), $value, $label);
    }

    /**
     * Flashes the pair for exactly the next response, appending so two
     * creations in one request both arrive, the same discipline notifications
     * and effects use.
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
     * The pairs flashed for the current response, in send order. This is what
     * the package shares to Inertia.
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
     * The wire payload, and deliberately nothing more. A descriptor for an
     * icon-bearing or thumbnailed select has no consumer in the renderer, so
     * the shape stays the three keys the display contract needs and admits a
     * fourth additively when something can render it.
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
     * created option is a wiring bug (a route reached by something other than a
     * select's createOptionUrl), not a condition to swallow: silently flashing
     * a pair nothing can consume is how a feature ships looking green.
     *
     * The shape guard is the second half. The token reaches the shared prop of
     * every subsequent response, so it is checked to be a plain correlation
     * token rather than escaped downstream, the same posture the ordering
     * vocabulary takes with an identifier (ADR-0045 O1).
     */
    private static function tokenFromRequest(): string
    {
        $token = request()->input(self::TOKEN_KEY);

        if ($token === null) {
            throw new InvalidArgumentException(sprintf('A created option is routed by the correlation token the client sends as "%s", and this request carries none. Send it from a route a select\'s createOptionUrl() submits to.', self::TOKEN_KEY));
        }

        if (! is_string($token) || preg_match('/^[A-Za-z0-9_-]{8,64}$/', $token) !== 1) {
            throw new InvalidArgumentException(sprintf('The "%s" value is not a plain correlation token (8 to 64 characters of A-Z, a-z, 0-9, hyphen or underscore).', self::TOKEN_KEY));
        }

        return $token;
    }
}
