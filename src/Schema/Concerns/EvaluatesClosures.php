<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use ReflectionFunction;
use ReflectionNamedType;

/**
 * Serialization-time closure evaluation (ADR-0017 D1). A non-Closure value
 * passes through unchanged. A Closure is resolved parameter by parameter: an
 * exact name match in $named first, then a scan of $named's values for one
 * that is an instance of the parameter's declared class type (so a parameter
 * named differently from its $named key, e.g. a `User $user` receiving the
 * value keyed `record`, still resolves), then the real container for a class
 * hinted parameter, then the parameter's own declared default, then null if
 * the parameter allows it, else an exception naming the parameter.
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
     * Evaluates a query-shaping closure and returns the Builder to carry on
     * with (ADR-0036 follow-up, 2026-07-26).
     *
     * NULL is legal and common: a Builder is mutable, so
     * `fn ($query) { $query->where(...); }` shapes the query and returns
     * nothing. Filament v5 supports that same void style with a plain
     * `?? $query` coalesce, and this keeps it.
     *
     * A non-null return of the WRONG type is author error, and it used to be
     * discarded silently, which meant a filter that quietly did not filter and
     * a page of unfiltered rows that looked like data. v5 does not swallow it,
     * it assigns the bad value and dies later somewhere confusing; refusing it
     * here names the closure at the point the mistake was made.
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
