<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\CanBeCompact;
use Oriel\Oriel\Schema\Concerns\CanBeContained;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * The container primitive (ADR-0028): a bordered surface with an optional
 * heading, description, column grid, and client-only collapse, mirroring the
 * verified Filament v5 Section. Supersedes the retired Card node.
 */
final class Section extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeCollapsed;
    use CanBeCompact;
    use CanBeContained;
    use CanDeferLoading;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;
    use HasContainerIcon;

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
     * A muted surface instead of the ordinary one (ADR-0086), for a section
     * that supports the one beside it rather than standing on its own.
     */
    public function secondary(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('secondary', $condition, false);
    }

    /**
     * Rules between the section's children instead of gaps (ADR-0086). The
     * renderer moves the padding from the content region onto each child, which
     * is what makes a divider run the full width, so this is a layout change
     * rather than a border.
     */
    public function divided(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('divided', $condition, false);
    }

    /**
     * A region at the end of the header row, beside the heading (ADR-0086).
     *
     * `headerActions()` IS THIS SAME REGION UNDER v5'S OTHER NAME, and that is
     * v5's own factoring rather than a shortcut: its `Section::setUp()` calls
     * `$this->afterHeader(fn (Section $component): array =>
     * $component->getHeaderActions())`, so header actions are the DEFAULT
     * content of the after-header slot and setting `afterHeader()` replaces
     * them. Oriel writes one slot from both setters, which reproduces that
     * precedence exactly: whichever call comes last wins.
     *
     * @param  array<Component>  $components
     */
    public function afterHeader(array $components): static
    {
        return $this->slot('after-header', $components);
    }

    /**
     * Actions beside the heading. v5's other name for afterHeader(); see there.
     *
     * @param  array<Component>  $components
     */
    public function headerActions(array $components): static
    {
        return $this->afterHeader($components);
    }

    /**
     * A footer region below the section's content (ADR-0032 P3), typically
     * actions. A named region rather than a string prop because its content is
     * components; it rides the ADR-0002 slots map, so an empty array serializes
     * to nothing at all.
     *
     * THIS IS ALSO v5'S `footerActions()`, which is why no such method exists.
     * v5 keeps two setters because its footer takes a Schema and its footer
     * actions take Actions, and its own `setUp()` resolves the second into the
     * first through `Schema::start()`/`end()`/`center()`/`between()` per
     * `footerActionsAlignment()`. In Oriel an Action IS a Component
     * (`Action.php` extends `Component`) and alignment is `Flex::align()`, so
     * `footer([Flex::make([$action->grow(false)])->align('end')])` is the whole
     * of `footerActions($action)` plus `footerActionsAlignment(Alignment::End)`
     * with no second setter and no fifth alignment vocabulary.
     *
     * The `grow(false)` is not decoration. A flex item grows by default
     * (ADR-0032 F1), so a lone action fills the row and there is no free space
     * for `align()` to distribute — the alignment silently does nothing. This
     * was found by looking at the page rather than by reading the builders.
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
