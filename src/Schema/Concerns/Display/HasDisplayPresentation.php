<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\Alignment;

/**
 * Presentation that applies to a rendered value wherever it appears: how it
 * aligns, whether it wraps, and its hover tooltip (ADR-0024 D4, extracted by
 * ADR-0036 E1).
 *
 * The static/closure split is the same one ADR-0024 D2 established: a static
 * value rides the component definition and leaves the value a scalar; a
 * closure is per record and rides the resolved cell instead.
 */
trait HasDisplayPresentation
{
    protected Alignment|Closure|null $alignment = null;

    protected bool|Closure $wrap = false;

    protected string|Closure|null $tooltip = null;

    /**
     * Aligns the rendered value. Resolved once at serialization with no record,
     * so a closure here is component level rather than per record. `start` is
     * the default and is omitted from the wire.
     */
    public function alignment(Alignment|string|Closure|null $alignment): static
    {
        if (is_string($alignment)) {
            $alignment = Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'The alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            ));
        }

        $this->alignment = $alignment;

        return $this;
    }

    public function alignStart(): static
    {
        return $this->alignment(Alignment::Start);
    }

    public function alignCenter(): static
    {
        return $this->alignment(Alignment::Center);
    }

    public function alignEnd(): static
    {
        return $this->alignment(Alignment::End);
    }

    /** Lets the value wrap onto multiple lines. Omitted from the wire when false. */
    public function wrap(bool|Closure $condition = true): static
    {
        $this->wrap = $condition;

        return $this;
    }

    /**
     * A hover tooltip. A static string rides the component definition; a
     * closure is per record and rides the resolved value. Rendered through the
     * native title attribute in v1.
     */
    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * The align/wrap/tooltip wire keys in canonical form, each omitted at its
     * default. Shared so a Column and an Entry cannot disagree about when a
     * presentation key appears.
     *
     * @return array<string, mixed>
     */
    protected function displayPresentationProps(): array
    {
        $props = [];

        $alignment = $this->alignment instanceof Closure ? $this->evaluate($this->alignment) : $this->alignment;

        if ($alignment instanceof Alignment) {
            $alignment = $alignment->value;
        }

        if (is_string($alignment) && $alignment !== 'start') {
            $props['align'] = $alignment;
        }

        if ((bool) $this->evaluate($this->wrap)) {
            $props['wrap'] = true;
        }

        if (! ($this->tooltip instanceof Closure) && $this->tooltip !== null) {
            $props['tooltip'] = $this->tooltip;
        }

        return $props;
    }
}
