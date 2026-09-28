<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;
use LogicException;
use Oriel\Oriel\Actions\MountedAction;
use ReflectionFunction;

/**
 * v5's mount seam, for a nested action (ADR-0114). `mountUsing()` runs on the page when the action
 * is clicked, before its modal opens, and a validation failure there declines the open: the parent
 * shows the errors and the modal never appears.
 *
 * v5 runs a mount for every action and makes `fillForm()` one. A root action's mount is its fill,
 * which here is `prefill()`, so this runs only on a nested action's mount pass, and it does not own
 * the fill.
 */
trait CanBeMounted
{
    private ?Closure $mountUsing = null;

    public function mountUsing(?Closure $callback): static
    {
        $this->mountUsing = $callback;

        return $this;
    }

    /** @internal */
    public function hasMountUsing(): bool
    {
        return $this->mountUsing !== null;
    }

    /**
     * Runs `mountUsing()` over the chain: null when the modal may open, else each message under
     * its key, the first message per key as Inertia shares errors. Never empty, since the failure
     * itself is the decline.
     *
     * @internal
     *
     * @param  list<MountedAction>  $mountedActions  root first, this action last
     * @return array<string, string>|null
     */
    public function mountErrors(array $mountedActions): ?array
    {
        if ($this->mountUsing === null) {
            return null;
        }

        try {
            $this->evaluate($this->mountUsing, [
                'parentAction' => $mountedActions[count($mountedActions) - 2] ?? null,
                'mountedActions' => $mountedActions,
                'record' => $this->modalRecord(),
            ]);
        } catch (ValidationException $exception) {
            $errors = array_map(static fn (array $messages): string => (string) ($messages[0] ?? ''), $exception->errors());

            return $errors === [] ? [MountedAction::REQUEST_KEY => __('oriel::actions.parent_needs_attention')] : $errors;
        }

        return null;
    }

    /**
     * The answer to a declined mount pass: the action carrying its errors and nothing to draw, so
     * no field closure reads a parent that has just failed.
     *
     * @internal
     *
     * @param  array<string, string>  $errors
     * @return array<string, mixed>
     */
    public function declinedMountNode(array $errors): array
    {
        return ['type' => $this->type(), 'key' => $this->keyValue(), 'props' => ['mountErrors' => $errors]];
    }

    private function refuseMountItCannotRun(): void
    {
        if ($this->mountUsing === null) {
            return;
        }

        $label = $this->propValue('label');
        $label = is_string($label) ? $label : 'action';

        if (! $this->hasForm) {
            throw new LogicException(sprintf('The action "%s" declares mountUsing() and declares no schema(). Its mount runs on the modal form\'s re-evaluation; a nested action without a form validates its parent in its handler through MountedAction::fromRequest().', $label));
        }

        if ($this->prefill !== null) {
            throw new LogicException(sprintf('The action "%s" declares both mountUsing() and prefill(). v5\'s fillForm() is itself a mountUsing(), so one replaces the other; keep one.', $label));
        }

        foreach (new ReflectionFunction($this->mountUsing)->getParameters() as $parameter) {
            if (in_array($parameter->getName(), ['schema', 'form'], true)) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for $%s, and here the mount does not own the fill: field defaults and prefill() do.', $label, $parameter->getName()));
            }
        }
    }
}
