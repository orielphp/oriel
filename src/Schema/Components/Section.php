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

    /**
     * Remember the open or closed state across visits (ADR-0032 P1), the v5
     * name. Implies collapsible for the same reason collapsed() does: there is
     * nothing to persist about a section that cannot close.
     *
     * Storage is the browser's localStorage, which is where Filament v5 puts it
     * too (an Alpine $persist keyed `section-{id}-isCollapsed`), so this is one
     * of the few persistence surfaces with no divergence to record. Identity is
     * the node key, falling back to the heading, hashed with the page path
     * renderer-side; the wire carries only the flag.
     */
    public function persistCollapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        return $this->collapsible()->propUnlessResolved('persistCollapsed', $condition, false);
    }

    /**
     * A footer region below the section's content (ADR-0032 P3), typically
     * actions. A named region rather than a string prop because its content is
     * components; it rides the ADR-0002 slots map, so an empty array serializes
     * to nothing at all.
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    /**
     * An aside region beside the section's content (ADR-0032 P3). The renderer
     * lays content and aside out as a two-column split from the md breakpoint
     * up and stacks below it; the section's own columns() grid still governs the
     * content region alone, so the two never fight over the same axis.
     *
     * @param  array<Component>  $components
     */
    public function aside(array $components): static
    {
        return $this->slot('aside', $components);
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
