<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Where the filters render, the form's column count and, for boxed layouts, its width. The three
 * always-visible layouts never read a width (v5 computes one and never uses it), so
 * filtersFormWidth() is refused there, checked at serialization because the two setters come in
 * either order.
 */
trait HasFilterLayout
{
    private ?FiltersLayout $filtersLayout = null;

    /** @var int|array<string, int>|null */
    private int|array|null $filtersFormColumns = null;

    private ?Width $filtersFormWidth = null;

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

    /** v5's FiltersLayout minus the inert Hidden. Dropdown, the default, is omitted. */
    public function filtersLayout(FiltersLayout $layout): static
    {
        $this->filtersLayout = $layout;

        return $this;
    }

    /**
     * The shared grid vocabulary: 1 to 12, or a breakpoint map. v5's per-layout default is derived
     * by the renderer from the layout it already receives, so an unset value is omitted.
     *
     * @param  int|array<string, int>  $columns
     */
    public function filtersFormColumns(int|array $columns): static
    {
        /** @var int|array<string, int> $normalized */
        $normalized = GridVocabulary::normalizeColumns($columns);

        $this->filtersFormColumns = $normalized;

        return $this;
    }

    /**
     * The shared Width vocabulary rather than a filters-only enum. Only the size scale v5's own
     * default spans (2xl to 6xl) is plausible, so the ends are refused here. Only for the six
     * boxed layouts (Dropdown, Modal, the before/after-content family); refused at serialization
     * for the three inline ones.
     */
    public function filtersFormWidth(Width $width): static
    {
        if (in_array($width, self::UNUSABLE_WIDTHS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Width::%s is not a usable filters form width: a filters form holds form fields, so it needs at least a readable column of room and gains nothing from filling the viewport. Choose a width between Width::Small and Width::SixExtraLarge.',
                $width->name,
            ));
        }

        $this->filtersFormWidth = $width;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    private function filterLayoutProps(): array
    {
        $props = [];

        if ($this->filtersLayout !== null && $this->filtersLayout !== FiltersLayout::Dropdown) {
            $props['filtersLayout'] = $this->filtersLayout->value;
        }

        if ($this->filtersFormColumns !== null) {
            $props['filtersFormColumns'] = $this->filtersFormColumns;
        }

        if ($this->filtersFormWidth !== null) {
            if ($this->filtersLayout !== null && in_array($this->filtersLayout, self::WIDTH_INERT_LAYOUTS, true)) {
                throw new InvalidArgumentException(sprintf(
                    'filtersFormWidth() has no effect on FiltersLayout::%s (wire value "%s"): Filament renders that layout inline above or below the table\'s content, and nothing ever reads a width there. Drop the filtersFormWidth() call, or choose a layout that reads it (Dropdown, Modal, BeforeContent, AfterContent, BeforeContentCollapsible, or AfterContentCollapsible).',
                    $this->filtersLayout->name,
                    $this->filtersLayout->value,
                ));
            }

            $props['filtersFormWidth'] = $this->filtersFormWidth->value;
        }

        return $props;
    }
}
