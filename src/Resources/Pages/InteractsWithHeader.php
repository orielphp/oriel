<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources\Pages;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\Flex;
use Oriel\Oriel\Schema\Components\Grid;
use Oriel\Oriel\Schema\Components\Heading;
use Oriel\Oriel\Schema\Components\Stack;
use Oriel\Oriel\Schema\Components\Text;

/**
 * The page header and the two widget bands of the four generic resource pages, under v5's names.
 * v5 spreads these across BasePage, InteractsWithHeaderActions and Page; here they live on the
 * resource pages only, because the base Page takes no header member, and they compose shipped
 * nodes.
 *
 * The header row is v5's (`panels/resources/css/components/header.css`): heading and subheading as
 * one group with the actions beside them, stacked below `sm`. It degrades to what it holds, so a
 * page with no actions and no subheading emits a bare Heading.
 */
trait InteractsWithHeader
{
    protected ?string $heading = null;

    protected ?string $subheading = null;

    public function getHeading(): string
    {
        return $this->heading ?? $this->getTitle();
    }

    /**
     * A nested resource's pages name their parent beneath the heading, the record title of the
     * parent the route names, since Oriel draws no breadcrumb to say whose records these are.
     */
    public function getSubheading(): ?string
    {
        if ($this->subheading !== null) {
            return $this->subheading;
        }

        $resource = $this->resource($this->request());
        $parent = $resource::getParentRecord();

        return $parent === null ? null : $resource::getParentResource()::getRecordTitle($parent);
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<Component>
     */
    protected function getHeaderWidgets(): array
    {
        return [];
    }

    /**
     * @return int|array<string, int>
     */
    public function getHeaderWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * @return array<Component>
     */
    protected function getFooterWidgets(): array
    {
        return [];
    }

    /**
     * @return int|array<string, int>
     */
    public function getFooterWidgetsColumns(): int|array
    {
        return 2;
    }

    /**
     * The page as v5 lays it out: header, header widgets, the body, footer widgets.
     *
     * @param  array<Component>  $body
     * @return array<Component>
     */
    protected function withHeader(array $body): array
    {
        return array_values(array_filter([
            $this->header(),
            $this->widgets($this->getHeaderWidgets(), $this->getHeaderWidgetsColumns()),
            ...$body,
            $this->widgets($this->getFooterWidgets(), $this->getFooterWidgetsColumns()),
        ]));
    }

    private function header(): Component
    {
        $heading = Heading::make($this->getHeading())->level(1);
        $subheading = $this->getSubheading();

        $title = $subheading === null ? $heading : Stack::make()->gap(2)->schema([
            $heading,
            Text::make($subheading)->color('gray')->size('lg'),
        ]);

        $actions = $this->getHeaderActions();

        Action::refuseRecordConditionsAt($actions, 'in the page header');

        // v5's record page hands its actions the page's record.
        if (method_exists($this, 'getRecord')) {
            $record = $this->getRecord();

            foreach ($actions as $action) {
                $action->recordUnlessSet($record);
            }
        }

        $actions = self::visibleOnly($actions);

        // The actions stay one row below `sm`, and grow(false) keeps them at their own width
        // beside the title from it.
        return $actions === [] ? $title : Flex::make([$title, Flex::make($actions)->grow(false)])->from('sm');
    }

    /**
     * @param  array<Component>  $widgets
     * @param  int|array<string, int>  $columns
     */
    private function widgets(array $widgets, int|array $columns): ?Grid
    {
        $widgets = self::visibleOnly($widgets);

        return $widgets === [] ? null : Grid::make($columns)->schema($widgets);
    }

    /**
     * A band or an action group decides from what it will draw, as v5 hides a widget band whose
     * filtered list is empty, so a hidden member leaves no empty container or gap.
     *
     * @template T of Component
     *
     * @param  array<T>  $components
     * @return list<T>
     */
    private static function visibleOnly(array $components): array
    {
        return array_values(array_filter($components, static fn (Component $component): bool => $component->isVisible()));
    }
}
