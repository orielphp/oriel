<?php

declare(strict_types=1);

namespace Oriel\Oriel\PHPStan;

use Closure;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\UnionType as AstUnionType;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ExtendedMethodReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\ClosureType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeUtils;
use PHPStan\Type\VerbosityLevel;

/**
 * Reports a closure literal passed to a builder setter that takes "a value or a Closure" when the
 * runtime would not resolve it as the author meant: a parameter name the evaluator never injects
 * (or silently nulls), a parameter whose declared type cannot hold the injected value, and a
 * declared return type no value of the setter's own type can match.
 *
 * It mirrors {@see EvaluatesClosures::evaluate()} step by step and
 * stays silent for anything it cannot prove: a closure in a variable, a first class callable, a
 * receiver of unknown type. A pure callback (a setter taking `Closure` alone) is checked for its
 * parameters, never its return, and only where `ClosureBags::CALLED_BY_NAME` says the builder
 * calls it by name; the rest it calls with positional arguments.
 *
 * @implements Rule<CallLike>
 */
final class ClosureInjectionRule implements Rule
{
    /** @var array<string, array<Node\Stmt>> */
    private array $parsed = [];

    public function __construct(private readonly ReflectionProvider $reflectionProvider) {}

    #[\Override]
    public function getNodeType(): string
    {
        return CallLike::class;
    }

    #[\Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof MethodCall && ! $node instanceof StaticCall) {
            return [];
        }

        if (! $node->name instanceof Identifier || $node->isFirstClassCallable()) {
            return [];
        }

        $receiver = $node instanceof MethodCall ? $scope->getType($node->var) : ($node->class instanceof Name ? $scope->resolveTypeByName($node->class) : $scope->getType($node->class));
        $method = $scope->getMethodReflection($receiver, $node->name->toString());

        if ($method === null) {
            return [];
        }

        $names = $this->bagOf($receiver);

        if ($names === null || $this->listed(ClosureBags::POSITIONAL, $receiver, $method)) {
            return [];
        }

        $returnsChecked = ! $this->listed(ClosureBags::UNTYPED_RESULT, $receiver, $method);
        $callbacksChecked = $this->listed(ClosureBags::CALLED_BY_NAME, $receiver, $method);

        $args = $node->getArgs();
        $variants = $method->getVariants();
        $parameters = ParametersAcceptorSelector::selectFromArgs($scope, $args, $variants)->getParameters();
        $errors = [];

        foreach ($args as $position => $arg) {
            if ($arg->unpack) {
                break;
            }

            $closure = $arg->value;

            if (! $closure instanceof ClosureExpr && ! $closure instanceof ArrowFunction) {
                continue;
            }

            $parameter = $this->parameterFor($arg, $position, $parameters);

            if ($parameter === null) {
                continue;
            }

            $valueOrClosure = $this->isValueOrClosure($parameter);

            if (! $valueOrClosure && ! ($callbacksChecked && $this->isPureCallback($parameter))) {
                continue;
            }

            $closureType = $scope->getType($closure);

            if (! $closureType instanceof ClosureType) {
                continue;
            }

            array_push($errors, ...$this->checkParameters($closure, $scope, $method, $names), ...($returnsChecked && $valueOrClosure ? $this->checkReturn($closureType, $parameter, $method, $receiver) : []));
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $names
     * @return list<IdentifierRuleError>
     */
    private function checkParameters(ClosureExpr|ArrowFunction $closure, Scope $scope, ExtendedMethodReflection $method, array $names): array
    {
        $errors = [];

        foreach ($closure->params as $param) {
            if (! $param->var instanceof Node\Expr\Variable || ! is_string($param->var->name)) {
                continue;
            }

            $name = $param->var->name;

            if (! array_key_exists($name, $names)) {
                if (! self::evaluatorResolves($param)) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'The closure passed to %s() takes $%s, a name the evaluator does not inject there (%s). It %s.',
                        self::setter($method),
                        $name,
                        self::allowed($names),
                        $param->type === null || ! self::allowsNull($param->type) ? 'throws at request time' : 'would be handed null without a word',
                    ))->identifier('oriel.closureParameter')->build();
                }

                continue;
            }

            $declared = $param->type === null ? new MixedType : $scope->getFunctionType($param->type, false, false);
            $injected = self::typeOf($names[$name]);

            if (self::disjoint($declared, $injected)) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'The closure passed to %s() takes $%s as %s, but the evaluator injects %s there.',
                    self::setter($method),
                    $name,
                    $declared->describe(VerbosityLevel::typeOnly()),
                    $injected->describe(VerbosityLevel::typeOnly()),
                ))->identifier('oriel.closureParameterType')->build();
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function checkReturn(ClosureType $closure, ExtendedParameterReflection $parameter, ExtendedMethodReflection $method, Type $receiver): array
    {
        $expected = TypeCombinator::remove($parameter->getType(), new ObjectType(Closure::class));

        if (! self::isScalarOrNull($expected) || $this->isCastWhereRead(TypeCombinator::removeNull($expected), $receiver, $method, $parameter)) {
            return [];
        }

        $returned = $closure->getReturnType();

        // A closure that answers nothing leaves the option unset, whatever the setter takes.
        if ($returned->isVoid()->yes() || ! self::disjoint(TypeCombinator::addNull($expected), $returned)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'The closure passed to %s() returns %s, but the setter takes %s.',
                self::setter($method),
                $returned->describe(VerbosityLevel::typeOnly()),
                $expected->describe(VerbosityLevel::typeOnly()),
            ))->identifier('oriel.closureReturn')->build(),
        ];
    }

    /**
     * A bool option is cast where it is read, so a closure may answer anything truthy (D29). Not
     * the setters that read the answer strictly (`ClosureBags::UNCAST_BOOL`), nor the ones whose
     * answer goes on the wire as given: those pass the parameter to `prop()`, which the rule reads
     * from the setter's own source.
     */
    private function isCastWhereRead(Type $expected, Type $receiver, ExtendedMethodReflection $method, ExtendedParameterReflection $parameter): bool
    {
        return $expected->isBoolean()->yes()
            && ! $this->listed(ClosureBags::UNCAST_BOOL, $receiver, $method)
            && ! $this->reachesWire($method, $parameter->getName());
    }

    private function reachesWire(ExtendedMethodReflection $method, string $parameter): bool
    {
        $native = $method->getDeclaringClass()->getNativeReflection()->getMethod($method->getName());
        $file = $native->getFileName();

        if ($file === false) {
            return false;
        }

        $finder = new NodeFinder;
        $this->parsed[$file] ??= (new ParserFactory)->createForNewestSupportedVersion()->parse((string) file_get_contents($file)) ?? [];

        return array_any($finder->findInstanceOf($this->parsed[$file], ClassMethod::class), static fn (ClassMethod $setter): bool => $setter->getStartLine() <= $native->getStartLine() && $native->getStartLine() <= $setter->getEndLine()
            && array_any($finder->findInstanceOf($setter->stmts ?? [], MethodCall::class), static fn (MethodCall $call): bool => $call->name instanceof Identifier
                && in_array($call->name->name, ['prop', 'propUnless', 'propUnlessResolved'], true)
                && array_any($call->getArgs(), static fn (Arg $arg): bool => $arg->value instanceof Node\Expr\Variable && $arg->value->name === $parameter)));
    }

    /**
     * The evaluator's order, from `EvaluatesClosures::evaluate()`, for a name it does not hold:
     * a single class type is resolved by type or from the container, a default value is taken, and
     * anything else is null when it allows it or an exception. Only the first two are fine.
     */
    private static function evaluatorResolves(Param $param): bool
    {
        return $param->default !== null || self::isSingleClassType($param->type);
    }

    /** A `ReflectionNamedType` that is not a builtin: `Foo`, `?Foo`, `Foo|null`. `self` and `parent` are no class the container can build. */
    private static function isSingleClassType(Node\ComplexType|Identifier|Name|null $type): bool
    {
        if ($type instanceof Name) {
            return ! in_array($type->toLowerString(), ['self', 'parent'], true);
        }

        if ($type instanceof NullableType) {
            return self::isSingleClassType($type->type);
        }

        if ($type instanceof AstUnionType && count($type->types) === 2) {
            $class = array_values(array_filter($type->types, static fn (Node $member): bool => $member instanceof Name && self::isSingleClassType($member)));
            $null = array_values(array_filter($type->types, static fn (Node $member): bool => $member instanceof Identifier && strtolower($member->name) === 'null'));

            return count($class) === 1 && count($null) === 1;
        }

        return false;
    }

    private static function allowsNull(Node\ComplexType|Identifier|Name $type): bool
    {
        if ($type instanceof NullableType) {
            return true;
        }

        if ($type instanceof Identifier) {
            return in_array(strtolower($type->name), ['mixed', 'null'], true);
        }

        if ($type instanceof AstUnionType) {
            return array_any($type->types, static fn (Node $member): bool => $member instanceof Identifier && in_array(strtolower($member->name), ['mixed', 'null'], true));
        }

        return false;
    }

    /**
     * @param  list<ParameterReflection>  $parameters
     */
    private function parameterFor(Arg $arg, int $position, array $parameters): ?ExtendedParameterReflection
    {
        $wanted = $arg->name?->toString();
        $found = $wanted === null
            ? ($parameters[$position] ?? null)
            : array_find($parameters, static fn (ParameterReflection $parameter): bool => $parameter->getName() === $wanted);

        return $found instanceof ExtendedParameterReflection ? $found : null;
    }

    /** A native type that holds a Closure beside at least one other thing. */
    private function isValueOrClosure(ExtendedParameterReflection $parameter): bool
    {
        $native = $parameter->getNativeType();
        $rest = TypeCombinator::remove($native, new ObjectType(Closure::class));

        return ! $rest->equals($native) && ! TypeCombinator::removeNull($rest) instanceof NeverType;
    }

    /** A native type that is `Closure` or `?Closure` and nothing else. */
    private function isPureCallback(ExtendedParameterReflection $parameter): bool
    {
        $native = $parameter->getNativeType();
        $rest = TypeCombinator::remove($native, new ObjectType(Closure::class));

        return ! $rest->equals($native) && TypeCombinator::removeNull($rest) instanceof NeverType;
    }

    /** @return array<string, string>|null */
    private function bagOf(Type $receiver): ?array
    {
        $classes = $receiver->getObjectClassNames();

        if ($classes === []) {
            return null;
        }

        $bag = [];

        foreach ($classes as $class) {
            if (! $this->reflectionProvider->hasClass($class)) {
                return null;
            }

            $reflection = $this->reflectionProvider->getClass($class);
            $names = ClosureBags::forClass($class, fn (string $candidate, string $root): bool => $reflection->is($root));

            if ($names === null) {
                return null;
            }

            $bag = [...$bag, ...$names];
        }

        return $bag;
    }

    /** @param array<class-string, list<string>> $list */
    private function listed(array $list, Type $receiver, ExtendedMethodReflection $method): bool
    {
        return array_any($receiver->getObjectClassNames(), fn (string $class): bool => ClosureBags::lists($list, $class, $method->getName(), fn (string $candidate, string $root): bool => $this->reflectionProvider->getClass($candidate)->is($root)));
    }

    /** @param array<string, string> $names */
    private static function allowed(array $names): string
    {
        return 'allowed: '.implode(', ', array_map(static fn (string $name): string => '$'.$name, array_keys($names)));
    }

    private static function setter(ExtendedMethodReflection $method): string
    {
        return basename(str_replace('\\', '/', $method->getDeclaringClass()->getName())).'::'.$method->getName();
    }

    /** A bag type: a `|` list of the builtin words and class names. */
    private static function typeOf(string $descriptor): Type
    {
        return TypeCombinator::union(...array_map(static fn (string $word): Type => match ($word) {
            'mixed' => new MixedType,
            'null' => new NullType,
            'int' => new IntegerType,
            'float' => new FloatType,
            'bool' => new BooleanType,
            'string' => new StringType,
            'array' => new ArrayType(new MixedType, new MixedType),
            'object' => new ObjectWithoutClassType,
            default => new ObjectType($word),
        }, explode('|', $descriptor)));
    }

    /** Neither holds the other and the evaluator's strict call would not coerce one into the other. */
    private static function disjoint(Type $declared, Type $injected): bool
    {
        return $declared->isSuperTypeOf($injected)->no()
            && $injected->isSuperTypeOf($declared)->no()
            && $declared->accepts($injected, true)->no();
    }

    /** Every member is a bool, an int, a float, a string or null: the only expected types the rule can judge. */
    private static function isScalarOrNull(Type $type): bool
    {
        if ($type instanceof NeverType) {
            return false;
        }

        return array_all(TypeUtils::flattenTypes($type), static fn (Type $member): bool => $member->isBoolean()->yes() || $member->isInteger()->yes() || $member->isFloat()->yes() || $member->isString()->yes() || $member->isNull()->yes());
    }
}
