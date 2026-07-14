<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Oriel\Oriel\Schema\Component;

final class Form extends Component
{
    /**
     * The action is the submit URL; passing it to make() mirrors the
     * Filament-style entrypoint where the essential argument comes first.
     */
    public static function make(?string $action = null): static
    {
        $form = parent::make();

        return $action === null ? $form : $form->action($action);
    }

    public function action(string $action): static
    {
        return $this->prop('action', $action);
    }

    /**
     * "post" is the wire default (ADR-0005 canonical form), so it is never
     * serialized; only a non-default verb is emitted.
     */
    public function method(string $method): static
    {
        return $method === 'post' ? $this : $this->prop('method', $method);
    }

    public function id(string $id): static
    {
        return $this->prop('id', $id);
    }

    public function submitLabel(string $label): static
    {
        return $this->prop('submitLabel', $label);
    }

    protected function type(): string
    {
        return 'form';
    }
}
