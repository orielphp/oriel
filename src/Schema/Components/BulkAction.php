<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/** Posts the selected row keys to action() in the request body; url() is refused. */
class BulkAction extends Action
{
    /** Rejected rather than left to render a link that silently ignores the selection. */
    #[\Override]
    public function url(string|Closure $url): static
    {
        throw new InvalidArgumentException('A bulk action operates on a selection and cannot navigate with url(); post the selected keys through action().');
    }

    /**
     * A field named like a selection key (records, mode, deselected) would collide in the merged
     * request body.
     *
     * @param  array<Component>  $components
     */
    #[\Override]
    public function schema(array $components): static
    {
        $this->assertNoReservedFieldName($components);

        return parent::schema($components);
    }

    /**
     * Modal content submits with the form, so the same guard applies.
     *
     * @param  array<Component>  $components
     */
    #[\Override]
    public function modalContent(array $components): static
    {
        $this->assertNoReservedFieldName($components);

        return parent::modalContent($components);
    }

    /** Refused: a bulk action IS the selection's dispatch site, so the flag would be redundant. */
    #[\Override]
    public function accessSelectedRecords(bool $condition = true): static
    {
        throw new InvalidArgumentException('A bulk action already carries the selection, so accessSelectedRecords() is redundant on it; the flag exists to give a PLAIN action the same payload.');
    }

    /**
     * Walks names rather than serializing: serializing would run every closure before any context
     * exists, and a closure asking for `$get` refuses there, so a reactive bulk form could not be
     * declared at all.
     *
     * @param  array<Component>  $components
     */
    private function assertNoReservedFieldName(array $components): void
    {
        foreach ($components as $root) {
            foreach ($root->reactiveComponents() as $component) {
                $name = $component->propValue('name');

                if (is_string($name) && in_array($name, ['records', 'mode', 'deselected'], true)) {
                    throw new InvalidArgumentException(sprintf(
                        'A bulk action form field cannot be named "%s": it collides with the selection payload (records, mode, deselected) merged into the submit body.',
                        $name,
                    ));
                }
            }
        }
    }

    #[\Override]
    protected function type(): string
    {
        return 'bulk-action';
    }
}
