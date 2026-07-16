<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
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
}
