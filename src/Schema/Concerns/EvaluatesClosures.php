<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Oriel\Oriel\Actions\MountedAction;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Serialization-time closure evaluation, in v5's order (ADR-0017 amendment). A non-Closure passes
 * through. A Closure is resolved parameter by parameter: an exact name match in $named; then a
 * value in $named by type as v5's typed injections hand one over, which is its own class, or the
 * record, a query or a collection by its base type (so `User $user` and `Model $m` receive the
 * value keyed `record`); then the evaluating component for a type it satisfies; then the container
 * for a class-hinted parameter, which never builds a model it has no binding for; then the declared
 * default, then null if allowed, else an exception naming the parameter.
 */
trait EvaluatesClosures
{
    /** The base types v5 hands a held value to beside its own class (actions/src/Action.php:592-601). */
    private const array BASE_TYPED_INJECTIONS = [Model::class, Builder::class, EloquentCollection::class, Collection::class];

    /**
     * @param  array<string, mixed>  $named
     */
    protected function evaluate(mixed $value, array $named = []): mixed
    {
        if (! $value instanceof Closure) {
            return $value;
        }

        $arguments = [];

        foreach (new ReflectionFunction($value)->getParameters() as $parameter) {
            $name = $parameter->getName();

            if (array_key_exists($name, $named)) {
                $arguments[] = $named[$name];

                continue;
            }

            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                $className = $type->getName();
                $matched = false;

                // An interface or a parent class a held value also satisfies is the container's to
                // answer, as in v5, so `Authenticatable $user` is the signed-in user rather than a
                // row that happens to be one.
                foreach ($named as $namedValue) {
                    if (is_object($namedValue) && (strcasecmp($namedValue::class, $className) === 0 || (in_array($className, self::BASE_TYPED_INJECTIONS, true) && $namedValue instanceof $className))) {
                        $arguments[] = $namedValue;
                        $matched = true;

                        break;
                    }
                }

                if ($matched) {
                    continue;
                }

                // Typed rather than named: the nearest parent, null at a root action or a first paint.
                if ($className === MountedAction::class && array_key_exists('parentAction', $named)) {
                    $arguments[] = $named['parentAction'];

                    continue;
                }

                // v5's self step: the evaluating component answers a type it satisfies.
                if ($this instanceof $className) {
                    $arguments[] = $this;

                    continue;
                }

                // A record the bag does not hold is no record: v5 never builds a fresh model.
                if ((class_exists($className) || interface_exists($className) || app()->bound($className)) && (! is_subclass_of($className, Model::class) || app()->bound($className))) {
                    $arguments[] = app()->make($className);

                    continue;
                }
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();

                continue;
            }

            if ($type !== null && $type->allowsNull()) {
                $arguments[] = null;

                continue;
            }

            throw new InvalidArgumentException(sprintf('Unable to resolve closure parameter $%s.', $name));
        }

        return $value(...$arguments);
    }

    /**
     * Evaluates a query-shaping closure and returns the Builder to carry on with.
     *
     * Null is legal and common: a Builder is mutable, so `fn ($query) { $query->where(...); }`
     * returns nothing, and v5 supports that with `?? $query`. A non-null return of the wrong type
     * is author error and is refused here, naming the closure; v5 assigns the bad value and dies
     * later somewhere confusing.
     *
     * @param  array<string, mixed>  $named
     * @param  Builder<covariant Model>  $fallback
     * @return Builder<covariant Model>
     */
    protected function evaluateBuilder(mixed $callback, array $named, Builder $fallback, string $context): Builder
    {
        $result = $this->evaluate($callback, $named);

        if ($result instanceof Builder) {
            return $result;
        }

        if ($result === null) {
            return $fallback;
        }

        throw new InvalidArgumentException(sprintf(
            'The %s closure must return an Eloquent builder or nothing (mutating the one it was given); it returned %s.',
            $context,
            get_debug_type($result),
        ));
    }
}
