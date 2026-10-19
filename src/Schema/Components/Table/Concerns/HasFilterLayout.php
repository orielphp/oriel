<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Where the filters render, the form's column count and, for boxed layouts, its width. The three
 * always-visible layouts never read a width (v5 computes one and never uses it), so
 * filtersFormWidth() is refused there, checked at serialization because the two setters come in
 * either order. Each setter takes v5's shapes: the enum or its string, a Closure resolved at
 * serialization, and null to clear what a configureUsing() default set.
 */
trait HasFilterLayout
{
    private FiltersLayout|string|Closure|null $filtersLayout = null;

    /** @var int|array<string, int>|Closure|null */
    private int|array|Closure|null $filtersFormColumns = null;

    private Width|string|Closure|null $filtersFormWidth = null;

    /** Rendered inline above or below the content, with no box to bound. */
    private const array WIDTH_INERT_LAYOUTS = [
        FiltersLayout::AboveContent,
        FiltersLayout::AboveContentCollapsible,
        FiltersLayout::BelowContent,
    ];

    /** Too narrow to hold a field, or a different layout decision altogether. */
    private const array UNUSABLE_WIDTHS = [
        Width::ExtraSmall,
        Width::SevenExtraLarge,
        Width::Screen,
    ];

    /**
     * v5's FiltersLayout minus the inert Hidden, as the case or its wire string. Dropdown, the
     * default, is omitted from the wire.
     */
    public function filtersLayout(FiltersLayout|string|Closure|null $layout): static
    {
        if (is_string($layout)) {
            self::layoutFromString($layout);
        }

        $this->filtersLayout = $layout;

        return $this;
    }

    /**
     * The shared grid vocabulary: 1 to 12, or a breakpoint map. v5's per-layout default is derived
     * by the renderer from the layout it already receives, so an unset value is omitted.
     *
     * @param  int|array<string, int>|Closure|null  $columns
     */
    public function filtersFormColumns(int|array|Closure|null $columns): static
    {
        if ($columns !== null && ! $columns instanceof Closure) {
            GridVocabulary::normalizeColumns($columns);
        }

        $this->filtersFormColumns = $columns;

        return $this;
    }

    /**
     * The shared Width vocabulary rather than a filters-only enum, as the case or its string. Only
     * the size scale v5's own default spans (2xl to 6xl) is plausible, so the ends are refused
     * here. Only for the six boxed layouts (Dropdown, Modal, the before/after-content family);
     * refused at serialization for the three inline ones.
     */
    public function filtersFormWidth(Width|string|Closure|null $width): static
    {
        if ($width !== null && ! $width instanceof Closure) {
            self::assertUsableWidth(self::widthFrom($width));
        }

        $this->filtersFormWidth = $width;

        return $this;
    }

    private function resolvedFiltersLayout(): ?FiltersLayout
    {
        $layout = $this->evaluate($this->filtersLayout);

        return match (true) {
            $layout instanceof FiltersLayout => $layout,
            is_string($layout) => self::layoutFromString($layout),
            default => null,
        };
    }

    private static function layoutFromString(string $layout): FiltersLayout
    {
        return FiltersLayout::tryFrom($layout) ?? throw new InvalidArgumentException(sprintf(
            'The filters layout "%s" is not one of %s.',
            $layout,
            implode(', ', array_map(static fn (FiltersLayout $case): string => $case->value, FiltersLayout::cases())),
        ));
    }

    private static function widthFrom(Width|string $width): Width
    {
        return $width instanceof Width ? $width : Width::tryFrom($width) ?? throw new InvalidArgumentException(sprintf(
            'The filters form width "%s" is not one of %s.',
            $width,
            implode(', ', array_map(static fn (Width $case): string => $case->value, Width::cases())),
        ));
    }

    private static function assertUsableWidth(Width $width): Width
    {
        if (in_array($width, self::UNUSABLE_WIDTHS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Width::%s is not a usable filters form width: a filters form holds form fields, so it needs at least a readable column of room and gains nothing from filling the viewport. Choose a width between Width::Small and Width::SixExtraLarge.',
                $width->name,
            ));
        }

        return $width;
    }

    /**
     * @return array<string, mixed>
     */
    private function filterLayoutProps(): array
    {
        $props = [];
        $layout = $this->resolvedFiltersLayout();

        if ($layout !== null && $layout !== FiltersLayout::Dropdown) {
            $props['filtersLayout'] = $layout->value;
        }

        $columns = $this->evaluate($this->filtersFormColumns);

        if (is_int($columns) || is_array($columns)) {
            /** @var int|array<string, int> $columns */
            $props['filtersFormColumns'] = GridVocabulary::normalizeColumns($columns);
        }

        $width = $this->evaluate($this->filtersFormWidth);

        if ($width instanceof Width || is_string($width)) {
            $width = self::assertUsableWidth(self::widthFrom($width));

            if ($layout !== null && in_array($layout, self::WIDTH_INERT_LAYOUTS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'filtersFormWidth() has no effect on FiltersLayout::%s (wire value "%s"): Filament renders that layout inline above or below the table\'s content, and nothing ever reads a width there. Drop the filtersFormWidth() call, or choose a layout that reads it (Dropdown, Modal, BeforeContent, AfterContent, BeforeContentCollapsible, or AfterContentCollapsible).',
                    $layout->name,
                    $layout->value,
                ));
            }

            $props['filtersFormWidth'] = $width->value;
        }

        return $props;
    }
}
