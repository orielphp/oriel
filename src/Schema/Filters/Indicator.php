<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use InvalidArgumentException;

/**
 * One active-filter chip, v5's `Tables\Filters\Indicator`: a label, an optional colour, whether it
 * can be removed, and which field of its filter removing it clears. The server writes every chip,
 * where the filter's options, relationship titles and closures live.
 *
 * Not ported: `removeLivewireClickHandler()` puts a Livewire JavaScript expression on the chip,
 * author script on the wire with no component to call, since a chip here is removed by rewriting
 * the URL; it is inert in v5 too, where `HasFilterIndicators` overwrites every handler. The label
 * is a plain string rather than v5's `Htmlable`, because a chip label passes no markup belt.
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

    /** Over the shared colour vocabulary; unset draws the neutral chip. */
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
     * The one field of the filter's state removing this chip clears; unset clears the whole
     * filter. For a query builder it names the top-level rule.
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
