<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Date and time formatting for a display value, shared by TextColumn and TextEntry. Every
 * formatter installs the one formatStateUsing slot, so the most recent wins, as in v5.
 *
 * A divergence on timezones: v5 resolves the global timezone only when its private `isDateTime`
 * flag is set, which `time()` never sets, so a `->time()` column silently uses
 * `config('app.timezone')` while v5's own docs say otherwise. Oriel applies the resolved timezone
 * to date(), time(), dateTime() and since() alike.
 *
 * since() renders v5's Carbon wording server side and also puts the ISO-8601 instant on the cell,
 * so the renderer repaints it from the client clock and keeps it fresh. v5 recomputes it per
 * Livewire render; an Inertia page never re-renders, so a server-only string would go stale. The
 * first paint is v5's wording.
 */
trait FormatsDateTimeState
{
    protected ?string $timezone = null;

    /** Whether since() is the installed formatter, which puts the instant on the cell. */
    protected bool $isSince = false;

    /**
     * The timezone every date, time and datetime formatter here resolves in, v5's timezone().
     * Unset, it is the application's timezone.
     */
    public function timezone(?string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    /** Formats the value as a date, server side, so the wire carries the string. */
    public function date(string $format = 'M j, Y'): static
    {
        $this->isSince = false;

        return $this->formatStateUsing($this->dateFormatter($format));
    }

    /** Formats the value as a date and time, server side. */
    public function dateTime(string $format = 'M j, Y H:i'): static
    {
        return $this->date($format);
    }

    /**
     * Formats the value as a time of day, server side. The default omits seconds to pair with
     * dateTime()'s `M j, Y H:i`; v5's is `H:i:s`, and a time() showing seconds beside a dateTime()
     * that does not would be inconsistent in one table.
     */
    public function time(string $format = 'H:i'): static
    {
        return $this->date($format);
    }

    /**
     * Formats the value as a relative time ("3 minutes ago") through the same Carbon
     * diffForHumans() call as v5's since(). The cell also carries the ISO-8601 instant under
     * `since`, so the renderer keeps the phrase current as the page ages; the server string is the
     * first paint.
     */
    public function since(): static
    {
        $this->isSince = true;

        return $this->formatStateUsing(function (mixed $state): mixed {
            $moment = $this->parseMoment($state);

            return $moment?->diffForHumans() ?? $state;
        });
    }

    /** A date tooltip beside whatever the value itself is formatted as. */
    public function dateTooltip(string $format = 'M j, Y'): static
    {
        return $this->tooltip($this->dateFormatter($format));
    }

    /** A date and time tooltip beside whatever the value itself is formatted as. */
    public function dateTimeTooltip(string $format = 'M j, Y H:i'): static
    {
        return $this->dateTooltip($format);
    }

    /** A time-of-day tooltip beside whatever the value itself is formatted as. */
    public function timeTooltip(string $format = 'H:i'): static
    {
        return $this->dateTooltip($format);
    }

    /**
     * A relative-time tooltip, the pairing with an absolute value: the cell reads "Mar 3, 2026"
     * and the tooltip "5 months ago". Unlike since(), it puts no instant on the wire: a tooltip is
     * read on demand, so its staleness is bounded by how long the page has been open, and a second
     * live clock per cell buys less than it costs.
     */
    public function sinceTooltip(): static
    {
        return $this->tooltip(function (mixed $state): ?string {
            return $this->parseMoment($state)?->diffForHumans();
        });
    }

    /**
     * The ISO-8601 instant a since() cell carries so the renderer can repaint the phrase from the
     * client clock. Empty for every other formatter.
     *
     * @return array<string, mixed>
     */
    protected function dateTimeCellDecoration(mixed $value, mixed $record): array
    {
        if (! $this->isSince) {
            return [];
        }

        $moment = $this->parseMoment($value);

        return $moment === null ? [] : ['since' => $moment->toIso8601String()];
    }

    /** The one place a raw state becomes a zoned Carbon, or null when it is not a moment at all. */
    private function parseMoment(mixed $state): ?Carbon
    {
        if (! ($state instanceof DateTimeInterface || is_string($state) || is_int($state) || is_float($state))) {
            return null;
        }

        if ($state === '') {
            return null;
        }

        $timezone = $this->timezone ?? config('app.timezone');

        return Carbon::parse($state)->setTimezone(is_string($timezone) ? $timezone : 'UTC');
    }

    /** The shared date-formatting closure, so a formatter and its tooltip cannot drift. */
    private function dateFormatter(string $format): Closure
    {
        return function (mixed $state) use ($format): mixed {
            if ($state === null) {
                return null;
            }

            return $this->parseMoment($state)?->format($format) ?? $state;
        };
    }
}
