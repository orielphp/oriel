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
use Oriel\Oriel\Schema\Support\PlaceholderScope;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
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

    /** What the closure returns is ignored, so one declaring a return type other than void is refused. */
    public function mountUsing(?Closure $callback): static
    {
        $returns = $callback === null ? null : new ReflectionFunction($callback)->getReturnType();

        if ($returns !== null && ! ($returns instanceof ReflectionNamedType && in_array($returns->getName(), ['void', 'never', 'null'], true))) {
            throw new LogicException(sprintf('The mountUsing() closure declares a %s return, and a mount\'s return value is ignored. Drop the return type or declare it void; a modal\'s data comes from prefill() or fillForm(), or from fillData() in a handler.', $returns));
        }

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

    /**
     * Whether the evaluator can resolve the parameter on a mount pass. A class type is tried
     * against the bag and then the container before any default or null, so a Model not named
     * $record would be built fresh, or fail, rather than be the row's.
     */
    private function mountResolves(ReflectionParameter $parameter): bool
    {
        if (in_array($parameter->getName(), ['parentAction', 'mountedActions', 'record', 'component', 'model', 'operation', 'context', 'parentRepeaterItemIndex', 'arguments'], true)) {
            return true;
        }

        $type = $parameter->getType();

        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            $class = $type->getName();

            if ($class === MountedAction::class || $this instanceof $class) {
                return true;
            }

            if (is_a($class, Model::class, true)) {
                return false;
            }

            return app()->bound($class) || (class_exists($class) && new ReflectionClass($class)->isInstantiable());
        }

        return ! $parameter->isVariadic() && ($parameter->isDefaultValueAvailable() || ($type !== null && $type->allowsNull()));
    }

    private function refuseMountItCannotRun(): void
    {
        if ($this->mountUsing === null) {
            return;
        }

        $label = $this->propValue('label');
        $label = is_string($label) ? $label : 'action';

        if (! $this->opensModal()) {
            throw new LogicException(sprintf('The action "%s" declares mountUsing() and opens no modal. Its mount runs before its modal opens; a nested action without one validates its parent in its handler through MountedAction::fromRequest().', $label));
        }

        if ($this->prefill !== null) {
            throw new LogicException(sprintf('The action "%s" declares both mountUsing() and prefill() or fillForm(). v5\'s fillForm() is itself a mountUsing(), so one replaces the other; keep one.', $label));
        }

        // Checked the way the evaluator resolves a parameter, so a closure that builds runs: by
        // name from the mount's bag, by type from the bag or the container, else a default or null.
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

            // Under an opener that holds a record, the page lends it on the mount pass.
            if ($name === 'record' && $type !== null && ! $type->allowsNull() && ! $parameter->isDefaultValueAvailable() && $this->placeholderScope !== PlaceholderScope::Row && $this->modalRecord() === null) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for a $record that cannot be null, and outside a table row there may be none: type it ?%s.', $label, $type instanceof ReflectionNamedType ? $type->getName() : 'Model'));
            }

            if (! $this->mountResolves($parameter)) {
                throw new LogicException(sprintf('The mountUsing() of the action "%s" asks for $%s, which a mount cannot supply: it is handed $parentAction, $mountedActions, $record and the action itself, a service the container builds, or a default. A record goes by the name $record.', $label, $name));
            }
        }
    }
}
