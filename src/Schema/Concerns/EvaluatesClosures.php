<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Actions\MountedAction;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Serialization-time closure evaluation. A non-Closure passes through. A Closure is resolved
 * parameter by parameter: an exact name match in $named, then a value in $named that is an
 * instance of the parameter's class type (so `User $user` receives the value keyed `record`), then
 * the container for a class-hinted parameter, then the declared default, then null if allowed,
 * else an exception naming the parameter.
 */
trait EvaluatesClosures
{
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

                foreach ($named as $namedValue) {
                    if ($namedValue instanceof $className) {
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

                if (class_exists($className) || interface_exists($className) || app()->bound($className)) {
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
