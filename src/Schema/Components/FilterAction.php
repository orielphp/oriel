<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use LogicException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Pages\Dashboard\Concerns\HasFiltersAction;

/**
 * v5's dashboard FilterAction: a header button whose modal form holds the page's filters. Apply
 * visits the page with the values in `filters[...]` (a GET, as the live filters form does) after
 * the form validates, and closing the modal changes nothing. The page uses `HasFiltersAction`.
 */
class FilterAction extends Action
{
    public const string KEY = 'filter';

    private ?Page $page = null;

    private ?string $applied = null;

    #[\Override]
    protected static function instantiate(): static
    {
        $action = parent::instantiate()
            ->label(self::chrome('tables.filters'))
            ->key(self::KEY)
            ->icon('funnel')
            ->color('gray');

        return $action
            ->fillForm(static fn (): array => $action->filtersPage()->filters ?? [])
            ->defaultAction(static function (array $data) use ($action): void {
                $action->applied = $action->filtersPage()->applyFilters($data); // @phpstan-ignore method.notFound
            })
            ->successRedirectUrl(static fn (): ?string => $action->applied);
    }

    /** @internal Lent by the page that draws it, as the page's record is lent to its other header actions. */
    public function forPage(Page $page): static
    {
        $this->page = $page;

        return $this;
    }

    private function filtersPage(): Page
    {
        if ($this->page === null || ! in_array(HasFiltersAction::class, class_uses_recursive($this->page), true)) {
            throw new LogicException(sprintf('%s draws a FilterAction, so it needs the HasFiltersAction trait to keep the filters it applies.', $this->page === null ? 'The page' : $this->page::class));
        }

        return $this->page;
    }
}
