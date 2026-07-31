<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Date and time formatting for a display value (ADR-0024 D4 for date/dateTime,
 * widened by ADR-0049), shared by TextColumn and TextEntry.
 *
 * Every formatter here installs the ONE formatStateUsing slot (ADR-0017 D4), so
 * the most recently called formatter wins, matching v5's single-slot precedence.
 *
 * THE TIMEZONE FIX (ADR-0049 D7, a recorded divergence). Filament v5 resolves the
 * global timezone only when its private `isDateTime` flag is set, and `time()`
 * never sets it, so a `->time()` column silently falls through to
 * `config('app.timezone')` while v5's own docs state the opposite
 * ("packages/tables/docs/02-columns/02-text.md:284-287" against
 * "packages/tables/src/Columns/Concerns/CanFormatState.php:478", verified at
 * v5.7.5). Oriel applies the resolved timezone identically to date(), time(),
 * dateTime() and since(), because a rule that holds for three of four formatters
 * is a bug rather than a design.
 *
 * THE RELATIVE-TIME LOCUS (ADR-0049 D1). since() renders v5's exact Carbon
 * wording server side AND puts the ISO-8601 instant on the cell, so the renderer
 * repaints it from the client clock once mounted and keeps it fresh. v5 computes
 * the string once per Livewire render and lets it decay; on Oriel's static Inertia
 * page nothing re-renders at all, so a server-only string would be strictly
 * staler here than in v5. The first paint is still v5's wording.
 */
trait FormatsDateTimeState
{
    protected ?string $timezone = null;

    /** Whether since() is the installed formatter, which is what puts the instant on the cell. */
    protected bool $isSince = false;

    /**
     * The timezone every date, time and datetime formatter on this component
     * resolves in, Filament v5's timezone(). Unset, it is the application's own
     * timezone.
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
     * Formats the value as a time of day, server side.
     *
     * The default omits seconds, pairing with dateTime() above. v5's own default
     * is `H:i:s`, but Oriel's shipped dateTime() default is `M j, Y H:i`, and a
     * time() that showed seconds beside a dateTime() that did not would be
     * inconsistent inside one table. Recorded in ADR-0049 rather than inherited.
     */
    public function time(string $format = 'H:i'): static
    {
        return $this->date($format);
    }

    /**
     * Formats the value as a human relative time ("3 minutes ago"), matching
     * Filament v5's since() through the same Carbon diffForHumans() call.
     *
     * The cell additionally carries the ISO-8601 instant under `since`, which is
     * what lets the renderer keep the phrase honest as the page ages (ADR-0049
     * D1). The server string remains the first paint.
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
     * A relative-time tooltip, the natural pairing with an absolute value: the
     * cell reads "Mar 3, 2026" and the tooltip reads "5 months ago".
     *
     * Unlike since(), this does NOT put an instant on the wire. A tooltip is
     * revealed on demand rather than read at a glance, so its staleness is
     * bounded by how long the reader has had the page open before hovering, and
     * a second live clock per cell buys less than it costs.
     */
    public function sinceTooltip(): static
    {
        return $this->tooltip(function (mixed $state): ?string {
            return $this->parseMoment($state)?->diffForHumans();
        });
    }

    /**
     * The ISO-8601 instant a since() cell carries so the renderer can repaint
     * the phrase from the client clock (ADR-0049 D1). Empty for every other
     * formatter, so no cell that does not need one grows a key.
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
