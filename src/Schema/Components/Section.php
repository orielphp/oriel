<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\CanBeCompact;
use Oriel\Oriel\Schema\Concerns\CanBeContained;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * v5's Section: a bordered surface with an optional heading, description, column grid and
 * client-only collapse.
 */
final class Section extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeCollapsed;
    use CanBeCompact;
    use CanBeContained;
    use CanBeDisabled;
    use CanDeferLoading;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;
    use HasContainerIcon;
    use HasInlineLabel;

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
     * Implies collapsible. Stored in localStorage, as v5 does; identity is the node key, else the
     * heading, hashed with the page path in the renderer.
     */
    public function persistCollapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        return $this->collapsible()->propUnlessResolved('persistCollapsed', $condition, false);
    }

    public function secondary(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('secondary', $condition, false);
    }

    /** The renderer moves the padding onto each child so a divider spans the full width. */
    public function divided(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('divided', $condition, false);
    }

    /**
     * headerActions() writes this same slot, as in v5 (whose header actions are the after-header
     * default); the last call wins.
     *
     * @param  array<Component>  $components
     */
    public function afterHeader(array $components): static
    {
        return $this->slot('after-header', $components);
    }

    /**
     * v5's other name for afterHeader().
     *
     * @param  array<Component>  $components
     */
    public function headerActions(array $components): static
    {
        return $this->afterHeader($components);
    }

    /**
     * Also v5's footerActions(): an Action is a Component, so
     * `footer([Flex::make([$action->grow(false)])->align('end')])` covers footerActions() plus its
     * alignment. The `grow(false)` matters: a flex item grows by default, leaving no space to
     * align in.
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    /**
     * Two columns from md up, stacked below; the section's columns() still governs the content
     * region alone.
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
