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
 * ADR-0100 D1: the page header and the two widget bands of the four generic
 * resource pages, under v5's names. v5 spreads these members across BasePage
 * (heading, subheading), InteractsWithHeaderActions (actions) and Page
 * (widgets); here they live on the resource pages only, because the base Page
 * takes no header member, and they compose shipped nodes: no node, no prop.
 *
 * The header row is v5's (`panels/resources/css/components/header.css:2`): the
 * heading and its subheading as one group with the actions beside them,
 * stacked below `sm` and a row from it. It degrades to what it holds, so a
 * page with no actions and no subheading still emits a bare Heading.
 */
trait InteractsWithHeader
{
    protected ?string $heading = null;

    protected ?string $subheading = null;

    public function getHeading(): string
    {
        return $this->heading ?? $this->getTitle();
    }

    public function getSubheading(): ?string
    {
        return $this->subheading;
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

        $actions = self::visibleOnly($this->getHeaderActions());

        // The actions stay one row below `sm`, and grow(false) keeps them at
        // their own width beside the title from it.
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
     * A band or an action group decides from what it will actually draw, as
     * v5's does (it hides a widget band whose filtered list is empty,
     * `panels/src/Pages/Page.php:443-465`), so a hidden member leaves no empty
     * container and no gap behind it.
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
