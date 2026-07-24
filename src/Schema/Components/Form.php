<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Concerns\FindsSelectFields;

final class Form extends Component
{
    use FindsSelectFields;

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
        return $this->propUnless('method', $method, 'post');
    }

    public function id(string $id): static
    {
        return $this->prop('id', $id);
    }

    public function submitLabel(string|Closure $label): static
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
     * Maps record state onto field defaults by name (ADR-0029 R4), eagerly:
     * the built tree is walked immediately, so fill() must be called after
     * the form's schema is complete. Each matching field routes the value
     * through its own fillDefault(), so canonical minimisation still applies
     * and the mapping stays compound-aware per the ADR-0027 shapes. A null
     * value is skipped (the renderer seeds the field's empty shape), a state
     * key matching no field is ignored, and a value whose shape does not fit
     * its field is ignored by that field, because record state legitimately
     * carries ids, timestamps, and columns the form does not show. fill()
     * overrides an existing default, including a closure default: on an edit
     * screen the record's state wins; a closure default on an unfilled field
     * still evaluates at serialization, unchanged.
     *
     * @param  array<string, mixed>  $state
     */
    public function fill(array $state): static
    {
        $state = array_filter($state, static fn (mixed $value): bool => $value !== null);

        if ($state !== []) {
            $this->fillComponents($this->componentChildren(), $state);
        }

        return $this;
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, mixed>  $state
     */
    private function fillComponents(array $components, array $state): void
    {
        foreach ($components as $component) {
            if ($component instanceof Field) {
                $name = $component->propValue('name');

                if (is_string($name) && array_key_exists($name, $state)) {
                    $component->fillDefault($state[$name]);
                }

                continue;
            }

            $this->fillComponents($component->componentChildren(), $state);
            $this->fillComponents($component->slotComponents(), $state);
        }
    }

    /**
     * The model context the form's relationship selects resolve against
     * (ADR-0031 D6), following Filament's model() naming. Eager like fill():
     * the built tree is walked immediately, so call it after the schema is
     * complete. The Resource pages call it automatically with the resource's
     * model.
     *
     * @param  class-string<Model>  $model
     */
    public function model(string $model): static
    {
        foreach ($this->selectFieldsIn($this->componentChildren()) as $select) {
            $select->resolveUsingModel($model);
        }

        return $this;
    }

    /**
     * Injects the resource options route URL (ADR-0031 D2) into every
     * async-search select that carries no explicit optionsUrl. Called by the
     * Resource pages; an app wiring its own route uses optionsUrl() directly.
     *
     * @param  callable(string): string  $urlFor
     */
    public function prepareAsyncOptionUrls(callable $urlFor): static
    {
        $this->injectAsyncOptionUrls($this->selectFieldsIn($this->componentChildren()), $urlFor);

        return $this;
    }

    /**
     * The async-search select the resource options route was asked for
     * (ADR-0031 D2), or null so the route 404s.
     */
    public function findAsyncSelect(string $name): ?Select
    {
        return $this->asyncSelectNamed($this->selectFieldsIn($this->componentChildren()), $name);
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
        $props['submitLabel'] ??= $this->chrome('forms.submit');

        return $props;
    }

    protected function type(): string
    {
        return 'form';
    }
}
