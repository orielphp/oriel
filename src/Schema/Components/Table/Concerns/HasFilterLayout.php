<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FiltersLayout;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\GridVocabulary;

/**
 * Where a table's filters render, and the two controls v5 layers on top of
 * placement (ADR-0051): the filter form's column count, and, for the
 * layouts that render filters inside a bounded box, that box's width.
 *
 * The three always-visible layouts (`AboveContent`, `AboveContentCollapsible`,
 * `BelowContent`) never read a width — v5 computes one for them
 * (`getFiltersFormWidth()`) and then no blade branch for those layouts ever
 * consumes it, a silent no-op Oriel's minimisation doctrine refuses to
 * reproduce. `filtersFormWidth()` is refused for those three layouts instead.
 * The refusal is checked in `filterLayoutProps()` rather than in either
 * setter, matching `HasFilters::filterSelectionProps()`'s precedent, because
 * `filtersLayout()` and `filtersFormWidth()` may be declared in either order
 * and only the final state at serialization is meaningful.
 */
trait HasFilterLayout
{
    private ?FiltersLayout $filtersLayout = null;

    /** @var int|array<string, int>|null */
    private int|array|null $filtersFormColumns = null;

    private ?Width $filtersFormWidth = null;

    /**
     * The three layouts v5 renders inline, above or below the table's
     * content, rather than inside a box a width could bound (verified
     * against `index.blade.php`; see `FiltersLayout`'s docblock).
     */
    private const array WIDTH_INERT_LAYOUTS = [
        FiltersLayout::AboveContent,
        FiltersLayout::AboveContentCollapsible,
        FiltersLayout::BelowContent,
    ];

    /**
     * The two ends of the `Width` scale a filters form has no use for: an
     * icon-narrow box cannot hold a form field, and a viewport-filling one is a
     * different layout decision than this control expresses. See
     * filtersFormWidth() for why the vocabulary is shared rather than narrowed.
     */
    private const array UNUSABLE_WIDTHS = [
        Width::ExtraSmall,
        Width::SevenExtraLarge,
        Width::Screen,
    ];

    /**
     * Where the filters render (ADR-0051), mirroring Filament v5's
     * `Filament\Tables\Enums\FiltersLayout` minus the inert `Hidden` case
     * (see `FiltersLayout`'s docblock). `Dropdown` is v5's default and
     * Oriel's, so it is omitted from the wire regardless of whether it was
     * left unset or set explicitly.
     */
    public function filtersLayout(FiltersLayout $layout): static
    {
        $this->filtersLayout = $layout;

        return $this;
    }

    /**
     * The filter form's column count, in the same bounded grid vocabulary as
     * every other columns prop in Oriel (ADR-0028/ADR-0032): a bare integer
     * 1-12, or a breakpoint-keyed array over default/sm/md/lg/xl/2xl.
     *
     * v5 derives a per-layout default when this is left unset
     * (`getFiltersFormColumns()`: a breakpoint ramp up to 5 columns for the
     * three always-visible above/below layouts, a bare 1 for the rest).
     * Oriel does not reproduce that lookup table in PHP: the renderer already
     * receives the resolved `filtersLayout` (or its Dropdown default) on the
     * same props object, so it can derive an identical default from the
     * layout it already has. An unset columns prop is therefore simply
     * omitted rather than pre-computed here, which is what keeps every table
     * that never calls this method byte-identical to before this method
     * existed.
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
     * The width of the filters box, in Oriel's existing `Width` vocabulary
     * (ADR-0018 D4) rather than a filters-only enum of its own. That is
     * deliberate: a second enum was written first, its nine cases were a strict
     * subset of `Width`'s twelve with identical wire values, and two vocabularies
     * for one concept is precisely what this codebase refuses — the renderer
     * would have needed a second width-to-class map, and an author holding
     * `Width::Large` would have found it rejected by a setter wanting a different
     * spelling of the same token.
     *
     * v5's own `Filament\Support\Enums\Width` carries 26 cases spanning three
     * vocabularies: a size scale, non-size keywords for arbitrary CSS sizing
     * (`none`, `full`, `min`, `max`, `fit`, `prose`, `container`) and a parallel
     * viewport scale (`screen-sm`..`screen-2xl`, `screen`). A filters form is a
     * bounded box holding a handful of fields, so only the size scale applies,
     * and only the part of it a filters form plausibly needs: v5's own derived
     * default never returns anything narrower than `2xl` or wider than `6xl`
     * (`packages/tables/src/Table/Concerns/HasFilters.php:319-327`, v5.7.5).
     * `Width` is bounded to twelve size tokens already, so the two ends outside
     * that range are refused HERE rather than made inexpressible by a narrower
     * type.
     *
     * Valid only for the six layouts that render filters inside a box —
     * `Dropdown`, `Modal`, and the before/after-content family in either its
     * plain or collapsible form. Refused at serialization for the three that
     * render inline and never read it (`AboveContent`,
     * `AboveContentCollapsible`, `BelowContent`).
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
