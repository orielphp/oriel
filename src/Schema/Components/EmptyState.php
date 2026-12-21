<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCompact;
use Oriel\Oriel\Schema\Concerns\CanBeContained;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;

/**
 * A required heading (an icon alone says nothing to a screen reader) and a footer. Required at
 * construction because Component::make() takes no parameters. Not the table's empty state, which
 * is table chrome.
 */
final class EmptyState extends Component
{
    use CanBeCompact;
    use CanBeContained;
    use CanReceiveExtraAttributes;
    use HasContainerIcon;

    #[\Override]
    public static function make(?string $heading = null): static
    {
        if ($heading === null) {
            throw new InvalidArgumentException('An empty state needs a heading: it is the only thing a screen reader has to go on, and its icon is decorative.');
        }

        $emptyState = self::instantiate();

        $emptyState->heading($heading);
        $emptyState->configure();

        return $emptyState;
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
     * Content below the text, typically the action that fills the emptiness.
     *
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    #[\Override]
    protected function type(): string
    {
        return 'empty-state';
    }
}
