<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Repeater;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * One Repeater item: the boundary the renderer needs to attach a handle, delete control and
 * collapse state. Its own type rather than a Stack, so a generated boundary is never confused with
 * an authored one. Only Repeater constructs one.
 */
final class RepeaterItem extends Component
{
    use HasLabel;

    /**
     * Only on a relationship-backed repeater's expanded items; its absence is the create marker
     * (new rows and the template carry none). It rides beside the index, which still names fields
     * and routes errors.
     */
    public function recordKey(string|int|float|bool $key): static
    {
        return $this->prop('recordKey', is_bool($key) ? (int) $key : $key);
    }

    #[\Override]
    protected function type(): string
    {
        return 'repeater-item';
    }
}
