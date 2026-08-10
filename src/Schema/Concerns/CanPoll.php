<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * A declared refresh cadence for a node whose value goes stale on its own
 * (ADR-0059 D2), shared by Stat and Chart.
 *
 * Filament v5 puts this on the Widget (`Widgets\Concerns\CanPoll`) because a
 * Livewire widget IS its own component, so the thing that declares a cadence
 * and the thing that re-renders are the same object. Oriel's equivalent unit is
 * the ADR-0039 region, and the maintainer elected v5's literal placement anyway:
 * the cadence rides the NODE, and the client resolves it against the region the
 * node happens to sit in.
 *
 * Two divergences from v5, both deliberate:
 *
 * - **Off by default.** v5's `$pollingInterval` is `'5s'`, so every chart and
 *   stats widget polls unless told not to. A server-driven page that silently
 *   issues a request every five seconds is a cost the author did not ask for,
 *   and canonical minimisation wants the unset case to serialize nothing.
 * - **A floor.** v5 declares none, so `'10ms'` is accepted and turns the page
 *   into a load generator against its own application. Anything under a second
 *   is refused at construction.
 *
 * The PHP surface takes v5's duration STRING (`'10s'`, `'750ms'`), the wire
 * carries milliseconds as an integer, because the client schedules in
 * milliseconds and a renderer should never be parsing a duration dialect.
 */
trait CanPoll
{
    /** The wire key. Milliseconds, integer. */
    private const string POLL_PROP = 'pollingInterval';

    /**
     * Below this a poll is a denial-of-service primitive pointed at the
     * author's own application rather than a refresh cadence.
     */
    private const int POLL_FLOOR_MS = 1000;

    private const string POLL_PATTERN = '/^(\d+)(ms|s)$/';

    protected string|Closure|null $pollingInterval = null;

    /**
     * How often this node's region is reloaded, in Filament's own duration
     * dialect: `'10s'`, `'750ms'`. Null (the default) disables polling, which
     * is also what an unset interval means, so there is one off state rather
     * than two.
     */
    public function pollingInterval(string|Closure|null $interval): static
    {
        if (is_string($interval)) {
            self::assertPollingInterval($interval);
        }

        $this->pollingInterval = $interval;

        return $this;
    }

    /**
     * Applied twice against the same value, the ADR-0017 amendment rule: once
     * at registration for a literal, where failing fast is the better authoring
     * signal, and once at serialization for what a Closure resolved to, which
     * registration could not see.
     */
    private static function assertPollingInterval(string $interval): int
    {
        if (preg_match(self::POLL_PATTERN, $interval, $matches) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'A polling interval is a duration such as "10s" or "750ms", but "%s" was given.',
                $interval,
            ));
        }

        $milliseconds = (int) $matches[1] * ($matches[2] === 's' ? 1000 : 1);

        if ($milliseconds < self::POLL_FLOOR_MS) {
            throw new InvalidArgumentException(sprintf(
                'A polling interval of "%s" is %dms, below the %dms floor: a faster poll is a load generator pointed at your own application, not a refresh.',
                $interval,
                $milliseconds,
                self::POLL_FLOOR_MS,
            ));
        }

        return $milliseconds;
    }

    /**
     * The poll key in canonical form, omitted entirely when polling is off.
     *
     * @return array<string, mixed>
     */
    protected function pollProps(): array
    {
        $interval = $this->evaluate($this->pollingInterval);

        if (! is_string($interval)) {
            return [];
        }

        return [self::POLL_PROP => self::assertPollingInterval($interval)];
    }
}
