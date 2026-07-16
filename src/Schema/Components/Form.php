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
        $form = self::instantiate();

        if ($action !== null) {
            $form->action($action);
        }

        $form->configure();

        return $form;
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

    /**
     * Opt-in: on a successful submit the renderer resets the form to its
     * creation-time defaults. Omitted from the wire when false, because the
     * default is to preserve values. That default is correct for edit-style
     * forms whose props refresh after save, where a reset would wrongly
     * restore creation-time defaults instead. See ADR-0005 (resetOnSuccess
     * amendment).
     */
    public function resetOnSuccess(bool $condition = true): static
    {
        return $condition ? $this->prop('resetOnSuccess', true) : $this;
    }

    /**
     * The submit label is a node owned translatable default (ADR-0014): it is
     * always present on the wire, resolved to the author's value when set and to
     * the localized default otherwise, so the renderer never has to supply an
     * English literal of its own.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();
        $props['submitLabel'] ??= (string) trans('oriel::forms.submit');

        return $props;
    }

    protected function type(): string
    {
        return 'form';
    }
}
