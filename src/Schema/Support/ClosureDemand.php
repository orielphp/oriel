<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Oriel\Oriel\Actions\MountedAction;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Components\Utilities\Set;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * What a closure asks injection to hand it, by the two routes the evaluator resolves a parameter:
 * its name or its declared type. One place states each rule. A union type never matches a type
 * rule, as the scanners it replaces did not.
 */
final readonly class ClosureDemand
{
    /** @var list<ReflectionParameter> */
    private array $parameters;

    private function __construct(Closure $closure)
    {
        $this->parameters = new ReflectionFunction($closure)->getParameters();
    }

    public static function of(Closure $closure): self
    {
        return new self($closure);
    }

    /** The name of the first parameter asking for the record: `$record`, or any Model typed one. */
    public function recordParameter(): ?string
    {
        return $this->firstParameter(static function (ReflectionParameter $parameter): bool {
            $type = $parameter->getType();

            return $parameter->getName() === 'record'
                || ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_a($type->getName(), Model::class, true));
        });
    }

    /** The name of the first parameter asking for the state it is computing: `$state` or `$rawState`. */
    public function stateParameter(): ?string
    {
        return $this->firstParameter(static fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['state', 'rawState'], true));
    }

    public function asksForGetOrSet(): bool
    {
        return array_any($this->parameters, static fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['get', 'set'], true)
            || self::typeIsAny($parameter, [Get::class, Set::class]));
    }

    public function asksForSet(): bool
    {
        return array_any($this->parameters, static fn (ReflectionParameter $parameter): bool => $parameter->getName() === 'set' || self::typeIsAny($parameter, [Set::class]));
    }

    /** `$parentAction`, `$mountedActions`, or a MountedAction. */
    public function asksForParent(): bool
    {
        return array_any($this->parameters, static fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['parentAction', 'mountedActions'], true)
            || self::typeIsAny($parameter, [MountedAction::class]));
    }

    /**
     * The arguments to call it with when every parameter is `$operation` or `$context` (an empty
     * list for none), else null: it asks for something an operation cannot answer.
     *
     * @return list<string>|null
     */
    public function operationArguments(string $operation): ?array
    {
        return array_all($this->parameters, static fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['operation', 'context'], true))
            ? array_fill(0, count($this->parameters), $operation)
            : null;
    }

    /** @param  callable(ReflectionParameter): bool  $test */
    private function firstParameter(callable $test): ?string
    {
        foreach ($this->parameters as $parameter) {
            if ($test($parameter)) {
                return $parameter->getName();
            }
        }

        return null;
    }

    /** @param  list<class-string>  $classes */
    private static function typeIsAny(ReflectionParameter $parameter, array $classes): bool
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType && in_array($type->getName(), $classes, true);
    }
}
