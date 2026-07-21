<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;

/**
 * The container primitive (ADR-0028): a bordered surface with an optional
 * heading, description, column grid, and client-only collapse, mirroring the
 * verified Filament v5 Section. Supersedes the retired Card node.
 */
final class Section extends Component
{
    use HasColumns;

    public static function make(?string $heading = null): static
    {
        $section = self::instantiate();

        if ($heading !== null) {
            $section->heading($heading);
        }

        $section->configure();

        return $section;
    }

    public function heading(string|Closure $heading): static
    {
        return $this->prop('heading', $heading);
    }

    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    public function collapsible(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('collapsible', $condition, false);
    }

    /**
     * Starts the section collapsed. Implies collapsible, as in Filament, so
     * the wire carries both flags explicitly and the renderer infers nothing.
     */
    public function collapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        return $this->collapsible()->propUnlessResolved('collapsed', $condition, false);
    }

    protected function columnsWireDefault(): int
    {
        return 1;
    }

    protected function type(): string
    {
        return 'section';
    }
}
