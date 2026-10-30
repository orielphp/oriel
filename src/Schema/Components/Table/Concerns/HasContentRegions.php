<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Enums\TableRegion;

/**
 * Five places inside the table node that draw the host's own nodes, where v5 injects markup
 * through TablesRenderHook: TOOLBAR_START, TOOLBAR_END, CONTENT_BEFORE and CONTENT_AFTER, plus
 * a footer after the pagination. Each is a named slot, so its nodes serialize as page content
 * does.
 */
trait HasContentRegions
{
    /** @param  array<Component>  $components */
    public function toolbarStart(array $components): static
    {
        return $this->region(TableRegion::ToolbarStart, $components);
    }

    /** @param  array<Component>  $components */
    public function toolbarEnd(array $components): static
    {
        return $this->region(TableRegion::ToolbarEnd, $components);
    }

    /** @param  array<Component>  $components */
    public function aboveContent(array $components): static
    {
        return $this->region(TableRegion::AboveContent, $components);
    }

    /** @param  array<Component>  $components */
    public function belowContent(array $components): static
    {
        return $this->region(TableRegion::BelowContent, $components);
    }

    /** @param  array<Component>  $components */
    public function footer(array $components): static
    {
        return $this->region(TableRegion::Footer, $components);
    }

    /**
     * The regions' nodes, for the page's walks that stop at a table.
     *
     * @return list<Component>
     */
    public function contentRegionComponents(): array
    {
        return $this->slotComponents();
    }

    /**
     * A bulk action is refused, as in the header: a selection reveals it, and a region is always
     * drawn.
     *
     * @param  array<Component>  $components
     */
    private function region(TableRegion $region, array $components): static
    {
        foreach ($components as $component) {
            if ($component instanceof Action || $component instanceof ActionGroup) {
                $this->assertNotBulk($component, sprintf('the table\'s %s region', $region->value));
            }
        }

        return $this->slot($region->value, $components);
    }
}
