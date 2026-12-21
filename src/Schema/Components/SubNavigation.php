<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Pages\Enums\SubNavigationPosition;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * A record page's sub navigation (v5's `getRecordSubNavigation()`) around the page's content: the
 * sibling pages as links, the current one marked, drawn at the start, the end or the top. A
 * record page builds it; the items are what `Page::generateNavigationItems()` returns.
 */
final class SubNavigation extends Component
{
    use ResolvesChrome;

    /**
     * @param  list<array<string, mixed>>  $items  each `{label, url, icon?, active?, group?, badge?}`
     */
    #[\Override]
    public static function make(array $items = [], SubNavigationPosition $position = SubNavigationPosition::Start): static
    {
        $node = self::instantiate();

        $node->prop('items', $items)
            ->propUnless('position', $position->value, SubNavigationPosition::Start->value)
            ->prop('label', self::chrome('resources.sub_navigation'));

        $node->configure();

        return $node;
    }

    #[\Override]
    protected function type(): string
    {
        return 'sub-navigation';
    }
}
