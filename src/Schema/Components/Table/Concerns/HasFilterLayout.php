<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Table\FilterSlot;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Where the filters render, the form's column count and, for boxed layouts, its width. The three
 * always-visible layouts never read a width, so filtersFormWidth() is refused there, checked at
 * serialization because the two setters come in either order. Each setter takes v5's shapes: the
 * enum or its string, a Closure resolved at serialization, and null to clear what a
 * configureUsing() default set.
 */
trait HasFilterLayout
{
    private FiltersLayout|string|Closure|null $filtersLayout = null;

    /** @var int|array<string, int>|Closure|null */
    private int|array|Closure|null $filtersFormColumns = null;

    private Width|string|Closure|null $filtersFormWidth = null;

    private string|Closure|null $filtersFormMaxHeight = null;

    private ?Closure $filtersFormSchema = null;

    /** Rendered inline above or below the content, with no box to bound. */
    private const array WIDTH_INERT_LAYOUTS = [
        FiltersLayout::AboveContent,
        FiltersLayout::AboveContentCollapsible,
        FiltersLayout::BelowContent,
        FiltersLayout::Hidden,
    ];

    /** Too narrow to hold a field, or a different layout decision altogether. */
    private const array UNUSABLE_WIDTHS = [
        Width::ExtraSmall,
        Width::SevenExtraLarge,
        Width::Screen,
        Width::Full,
    ];

    /**
     * FiltersLayout minus the inert Hidden, as the case or its wire string. Dropdown, the default,
     * is omitted from the wire.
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

    /**
     * v5's `filtersFormMaxHeight()`: a plain CSS length bounding the dropdown's scroll area, the one
     * layout v5 reads it in. Checked at serialization, since it may come before filtersLayout().
     */
    public function filtersFormMaxHeight(string|Closure|null $height): static
    {
        $this->filtersFormMaxHeight = $height;

        return $this;
    }

    /**
     * v5's `filtersFormSchema()`: the closure receives `filters`, each drawable filter's stand-in
     * keyed by name, and returns layout components placing them. Filters it leaves out follow, in
     * declaration order, so none disappears from the form, which v5 does (a divergence).
     *
     * @param  Closure(array<string, FilterSlot>): array<Component>|null  $schema
     */
    public function filtersFormSchema(?Closure $schema): static
    {
        $this->filtersFormSchema = $schema;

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

        $height = $this->evaluate($this->filtersFormMaxHeight);

        if ($height !== null) {
            if (! is_string($height) || preg_match('/^\d+(\.\d+)?(px|rem|em|ch|vh|dvh|svh|lvh|vw|%)$/', $height) !== 1) {
                throw new InvalidArgumentException(sprintf('filtersFormMaxHeight() takes a plain CSS length such as "20rem" or "50vh", not %s.', is_string($height) ? '"'.$height.'"' : get_debug_type($height)));
            }

            if ($layout !== null && $layout !== FiltersLayout::Dropdown) {
                throw new InvalidArgumentException(sprintf('filtersFormMaxHeight() has no effect on FiltersLayout::%s: Filament reads it only in the dropdown. Drop the call, or use the Dropdown layout.', $layout->name));
            }

            $props['filtersFormMaxHeight'] = $height;
        }

        if ($this->filtersFormSchema !== null) {
            $props['filtersFormSchema'] = $this->filtersFormSchemaNodes($layout);
        }

        return $props;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filtersFormSchemaNodes(?FiltersLayout $layout): array
    {
        if ($layout === FiltersLayout::Hidden) {
            throw new InvalidArgumentException('filtersFormSchema() has no effect on FiltersLayout::Hidden, which draws no form. Drop the call, or choose a layout that draws one.');
        }

        $slots = [];

        foreach ($this->filters as $filter) {
            if (! $filter->isPlacedInRegion()) {
                $slots[$filter->name()] = FilterSlot::for($filter->name());
            }
        }

        $components = $this->evaluate($this->filtersFormSchema, ['filters' => $slots]) ?? [];

        if (! is_array($components) || array_any($components, static fn (mixed $component): bool => ! $component instanceof Component)) {
            throw new InvalidArgumentException('The filtersFormSchema() closure must return an array of components.');
        }

        /** @var array<Component> $components */
        $placed = [];

        foreach ($components as $component) {
            foreach ([$component, ...$component->subtreeComponents()] as $inner) {
                if ($inner instanceof Field) {
                    throw new InvalidArgumentException(sprintf('filtersFormSchema() takes only layout components and filters, and it was given a %s. A filter that needs fields declares them in its own schema().', class_basename($inner)));
                }

                if ($inner instanceof FilterSlot) {
                    if (isset($placed[$inner->filterName()])) {
                        throw new InvalidArgumentException(sprintf('filtersFormSchema() places the filter "%s" twice. Each filter draws once.', $inner->filterName()));
                    }

                    $placed[$inner->filterName()] = true;
                }
            }
        }

        $rest = array_values(array_diff_key($slots, $placed));

        return array_values(array_map(static fn (Component $component): array => $component->toNode(), [...$components, ...$rest]));
    }
}
