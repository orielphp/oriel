<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * A refresh cadence for a node whose value goes stale on its own, shared by Stat and Chart. v5
 * puts this on the Widget because a Livewire widget is its own component; Oriel's equivalent unit
 * is the region, but the cadence rides the node, as in v5, and the client resolves it against the
 * region the node sits in.
 *
 * Two deliberate divergences. Off by default: v5's `$pollingInterval` is `'5s'`, so every widget
 * polls unless told not to, a cost the author did not ask for. A floor: v5 accepts `'10ms'`, which
 * turns the page into a load generator against its own application; anything under a second is
 * refused.
 *
 * The PHP surface takes v5's duration string (`'10s'`, `'750ms'`); the wire carries integer
 * milliseconds, so the renderer never parses a duration dialect.
 */
trait CanPoll
{
    /** The wire key, in integer milliseconds. */
    private const string POLL_PROP = 'pollingInterval';

    /** Below this a poll is a load generator pointed at the author's own application. */
    private const int POLL_FLOOR_MS = 1000;

    private const string POLL_PATTERN = '/^(\d+)(ms|s)$/';

    protected string|Closure|null $pollingInterval = null;

    /**
     * How often this node's region reloads, in v5's duration dialect: `'10s'`, `'750ms'`. Null,
     * the default, disables polling.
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
     * Applied twice: at registration for a literal, where failing fast is the better signal, and
     * at serialization for what a Closure resolved to.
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
