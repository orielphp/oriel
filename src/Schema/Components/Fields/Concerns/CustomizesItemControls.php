<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use LogicException;
use Oriel\Oriel\Schema\Components\Action;

/**
 * v5's deleteAction(), cloneAction() and addAction() on a Repeater and a Builder, in
 * ModalTableSelect::selectAction()'s bounded shape: the closure receives the control as a built
 * `$action`, evaluated on the server, and only what the item chrome draws survives. A control
 * draws its label and a confirmation (requiresConfirmation() with the modal's heading,
 * description and button labels, and its color on the confirm button); any other setting is
 * refused rather than ignored.
 *
 * A remove or duplicate label is the button's accessible name, so it carries the item's position:
 * one without `:position` has it appended, where v5 names every row's button alike.
 */
trait CustomizesItemControls
{
    private ?Closure $modifyDeleteActionUsing = null;

    private ?Closure $modifyCloneActionUsing = null;

    private ?Closure $modifyAddActionUsing = null;

    /** The modal chrome a confirmation draws. */
    private const array CONFIRMATION_KEYS = ['heading', 'description', 'submitLabel', 'cancelLabel'];

    public function deleteAction(?Closure $callback): static
    {
        $this->modifyDeleteActionUsing = $callback;

        return $this;
    }

    public function cloneAction(?Closure $callback): static
    {
        $this->modifyCloneActionUsing = $callback;

        return $this;
    }

    public function addAction(?Closure $callback): static
    {
        $this->modifyAddActionUsing = $callback;

        return $this;
    }

    /**
     * Folds each declared customiser into the resolved props: a label into the control's own
     * label, a confirmation into `{control}Confirmation`. A control the field does not draw is
     * left alone.
     *
     * @param  array<string, mixed>  $props  with translations and addActionLabel already resolved
     * @return array<string, mixed>
     */
    protected function withItemControlActions(array $props, bool $addCanConfirm = true): array
    {
        /** @var array<string, string> $translations */
        $translations = is_array($props['translations'] ?? null) ? $props['translations'] : [];

        $controls = [
            'delete' => [$this->modifyDeleteActionUsing, $translations['remove'] ?? null, 'danger'],
            'clone' => [$this->modifyCloneActionUsing, $translations['clone'] ?? null, null],
            'add' => [$this->modifyAddActionUsing, is_string($props['addActionLabel'] ?? null) ? $props['addActionLabel'] : null, null],
        ];

        foreach ($controls as $name => [$callback, $label, $color]) {
            if ($callback === null || $label === null) {
                continue;
            }

            $make = static fn (): Action => $color === null ? Action::make($label) : Action::make($label)->color($color);
            $default = $make()->toNode()['props'] ?? [];
            $action = $make();
            $modified = $this->evaluate($callback, ['action' => $action]);
            $action = $modified instanceof Action ? $modified : $action;

            [$changedLabel, $confirmation] = $this->drawnItemControl($name, $action, is_array($default) ? $default : [], $name !== 'add' || $addCanConfirm);

            if ($changedLabel !== null) {
                if ($name === 'add') {
                    $props['addActionLabel'] = $changedLabel;
                } else {
                    $translations[$name === 'delete' ? 'remove' : 'clone'] = str_contains($changedLabel, ':position') ? $changedLabel : $changedLabel.' :position';
                }
            }

            if ($confirmation !== null) {
                $props[$name.'Confirmation'] = $confirmation;
            }
        }

        if ($translations !== []) {
            $props['translations'] = $translations;
        }

        return $props;
    }

    /**
     * @param  array<array-key, mixed>  $default
     * @return array{0: string|null, 1: array<string, mixed>|null}
     */
    private function drawnItemControl(string $name, Action $action, array $default, bool $canConfirm): array
    {
        $node = $action->toNode();
        $props = is_array($node['props'] ?? null) ? $node['props'] : [];
        $field = sprintf("%sAction() on %s::make('%s')", $name, class_basename(static::class), $this->fieldName() ?? '');
        $refuse = static fn (string $setting): LogicException => new LogicException(sprintf(
            '%s %s, which the %s control does not draw. It draws a label and a confirmation; keep to those.',
            $field,
            $setting,
            ['delete' => 'remove', 'clone' => 'duplicate', 'add' => 'add'][$name] ?? $name,
        ));

        if (isset($node['children']) || isset($node['slots'])) {
            throw $refuse('gives the action modal content');
        }

        if ($action->carriesKeyBindings()) {
            throw $refuse('sets keyBindings()');
        }

        if (! $action->isVisible()) {
            throw $refuse('hides the action (turn the control off with deletable(false), addable(false) or cloneable(false))');
        }

        $confirms = ($props['confirm'] ?? false) === true;

        if ($confirms && ! $canConfirm) {
            throw new LogicException($field.' asks for a confirmation, and the add control opens the block picker, which has no confirmation step. Drop requiresConfirmation().');
        }

        foreach ($props as $key => $value) {
            if (in_array($key, ['label', 'confirm', 'modal'], true) || ($key === 'color' && ($confirms || $value === ($default['color'] ?? null)))) {
                continue;
            }

            if (($default[$key] ?? null) !== $value) {
                throw $refuse('sets '.$key);
            }
        }

        $label = is_string($props['label'] ?? null) && $props['label'] !== ($default['label'] ?? null) ? $props['label'] : null;

        if (! $confirms) {
            return [$label, null];
        }

        $modal = (array) ($props['modal'] ?? []);
        $unsupported = array_diff(array_keys($modal), self::CONFIRMATION_KEYS);

        if ($unsupported !== []) {
            throw $refuse('sets the modal\'s '.implode(', ', $unsupported));
        }

        return [$label, [...$modal, ...(isset($props['color']) ? ['color' => $props['color']] : [])]];
    }
}
