<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use InvalidArgumentException;

/**
 * One active-filter chip (ADR-0097 D2), mirroring Filament v5's
 * `Tables\Filters\Indicator`: a label, an optional colour, whether it can be
 * removed, and which one field of its filter removing it clears.
 *
 * THE SERVER WRITES EVERY CHIP. Before ADR-0097 the renderer derived chips from
 * each filter's applied value; the 2026-09-23 checkpoint elected to replace that
 * derivation with v5's server-authored indicators, so what a chip says is decided
 * where the filter's options, relationship titles and closures already live.
 *
 * WHAT IS NOT PORTED. `removeLivewireClickHandler()` puts a Livewire JavaScript
 * expression on the chip, which would be author script on the wire, and there is
 * no component for it to call: a chip here is removed by rewriting the URL.
 * It is inert in v5 as well, where `HasFilterIndicators` overwrites every
 * filter indicator's handler unconditionally (`Table/Concerns/HasFilterIndicators.php:30-34`
 * at v5.8.4). And the label is a plain string rather than v5's `Htmlable`,
 * because a chip label passes no markup belt.
 */
final class Indicator
{
    private ?string $color = null;

    private bool $removable = true;

    private ?string $removeField = null;

    private function __construct(private string $label) {}

    public static function make(string $label): self
    {
        return new self($label);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** Over the shared Filament colour vocabulary; unset draws the neutral chip. */
    public function color(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    /** A chip the reader cannot remove draws no remove control, and clear-all skips its filter. */
    public function removable(bool $condition = true): self
    {
        $this->removable = $condition;

        return $this;
    }

    /**
     * The one field of the filter's state removing this chip clears. Unset
     * clears the whole filter. For a query builder it names the top-level rule.
     */
    public function removeField(?string $field): self
    {
        if ($field === '') {
            throw new InvalidArgumentException('An indicator\'s removeField() names a field of its filter, so it cannot be empty. Pass null to clear the whole filter.');
        }

        $this->removeField = $field;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function isRemovable(): bool
    {
        return $this->removable;
    }

    public function getRemoveField(): ?string
    {
        return $this->removeField;
    }

    /**
     * Canonical form: every key but the label is omitted at its default.
     *
     * @return array{label: string, color?: string, removable?: false, removeField?: string}
     */
    public function toArray(): array
    {
        $wire = ['label' => $this->label];

        if ($this->color !== null) {
            $wire['color'] = $this->color;
        }

        if (! $this->removable) {
            $wire['removable'] = false;
        }

        if ($this->removeField !== null) {
            $wire['removeField'] = $this->removeField;
        }

        return $wire;
    }
}
