<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LogicException;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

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

    /**
     * Read where the action is drawn, so the mount is left out: it runs on the action's own mount
     * pass, which fetches the record itself, never where its opener's modal draws it.
     */
    public function readsRecord(): bool
    {
        $values = (array) $this;

        // By the property, not the value: the same closure may also be drawn.
        unset($values["\0".self::class."\0mountUsing"]);

        return self::holdsRecordReader($values);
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

    /** A single class type the mount hands over: a parent, the record, or this action itself. */
    private function mountSuppliesType(?ReflectionType $type): bool
    {
        if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return false;
        }

        $class = $type->getName();

        return $class === MountedAction::class || is_a($class, Model::class, true) || $this instanceof $class;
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

        // Checked against what a mount supplies, by name or by type: anything else would reach the
        // container, or fail to resolve, on every click.
        foreach (new ReflectionFunction($this->mountUsing)->getParameters() as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();
            $parts = match (true) {
                $type instanceof ReflectionNamedType => [$type],
                $type instanceof ReflectionUnionType => $type->getTypes(),
                default => [],
            };
            $classes = array_map(static fn (ReflectionType $part): string => $part instanceof ReflectionNamedType ? $part->getName() : '', $parts);

            if (in_array($name, ['schema', 'form'], true) || in_array(Form::class, $classes, true)) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for $%s, and here the mount does not own the fill: field defaults and prefill() do.', $label, $name));
            }

            if (in_array($name, ['get', 'set', 'state', 'rawState'], true) || array_intersect($classes, [Get::class, Set::class]) !== []) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for $%s, and a mount writes and reads no form state: it runs before the form exists. Read parents through $parentAction or $mountedActions.', $label, $name));
            }

            if (! in_array($name, ['parentAction', 'mountedActions', 'record', 'component', 'model', 'operation', 'context'], true) && ! $this->mountSuppliesType($type)) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for $%s, which a mount cannot supply: it is handed $parentAction, $mountedActions, $record and the action itself.', $label, $name));
            }
        }
    }
}
