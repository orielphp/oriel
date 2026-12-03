<?php

declare(strict_types=1);

use Oriel\Oriel\PHPStan\ClosureBags;
use Oriel\Oriel\Schema\Columns\ColumnGroup;
use Oriel\Oriel\Schema\Columns\TextColumn;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Stat;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\TextEntry;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/** The registry as the rule reads it: a class is, or extends, a root. */
function closureBagNames(string $class): array
{
    return ClosureBags::forClass($class, static fn (string $candidate, string $root): bool => is_a($candidate, $root, true)) ?? [];
}

/** The names a class's own builders inject, read from the source of the class, its parents and its traits. */
function closureBagSourceNames(): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $finder = new NodeFinder;
    $perFile = [];
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file;

        if (! str_ends_with($path, '.php') || str_contains($path, '/src/PHPStan/')) {
            continue;
        }

        $ast = new NodeTraverser(new NameResolver)->traverse($parser->parse((string) file_get_contents($path)) ?? []);
        $names = [];
        $keys = static function (Array_ $array) use (&$names, &$keys): void {
            foreach ($array->items as $item) {
                if ($item->key instanceof String_) {
                    $names[$item->key->value] = true;
                }

                if ($item->value instanceof Array_) {
                    $keys($item->value);
                }
            }
        };

        foreach ($finder->findInstanceOf($ast, Node\Expr\CallLike::class) as $call) {
            if (($call instanceof MethodCall || $call instanceof StaticCall) && $call->name instanceof Node\Identifier && str_starts_with($call->name->name, 'evaluate')) {
                foreach ($call->getArgs() as $arg) {
                    if ($arg->value instanceof Array_) {
                        $keys($arg->value);
                    }
                }
            }
        }

        foreach ($finder->findInstanceOf($ast, Node\Expr\Assign::class) as $assign) {
            if ($assign->var instanceof Node\Expr\Variable && is_string($assign->var->name) && preg_match('/^(injections?|named|extras?)$/', $assign->var->name) === 1) {
                foreach ($finder->findInstanceOf([$assign->expr], Array_::class) as $array) {
                    $keys($array);
                }
            }
        }

        foreach ($finder->findInstanceOf($ast, ClassMethod::class) as $method) {
            if (in_array($method->name->name, ['bag', 'evaluationBag', 'namedBag', 'displayInjections', 'closureState'], true)) {
                foreach ($finder->findInstanceOf($method->stmts ?? [], Array_::class) as $array) {
                    $keys($array);
                }
            }

            if ($method->name->name === 'selfInjectionName') {
                foreach ($finder->findInstanceOf($method->stmts ?? [], String_::class) as $literal) {
                    $names[$literal->value] = true;
                }
            }
        }

        $perFile[realpath($path)] = array_keys($names);

        foreach ($finder->findInstanceOf($ast, Node\Stmt\Class_::class) as $class) {
            if ($class->namespacedName !== null) {
                $classes[] = $class->namespacedName->toString();
            }
        }
    }

    $filesOf = static function (ReflectionClass $class) use (&$filesOf): array {
        $files = [(string) $class->getFileName()];

        foreach ($class->getTraits() as $trait) {
            $files = [...$files, ...$filesOf($trait)];
        }

        return $files;
    };

    $cache = [];

    foreach ($classes as $name) {
        if (! class_exists($name)) {
            continue;
        }

        $reflection = new ReflectionClass($name);
        $files = [];

        for ($class = $reflection; $class !== false; $class = $class->getParentClass()) {
            $files = [...$files, ...$filesOf($class)];
        }

        $evaluates = array_any($files, static fn (string $file): bool => str_ends_with($file, 'Concerns/EvaluatesClosures.php'));

        if ($evaluates) {
            $cache[$name] = array_values(array_unique(array_merge(...array_map(static fn (string $file): array => $perFile[$file] ?? [], $files))));
        }
    }

    return $cache;
}

it('holds every name the builders inject, for every class that evaluates closures', function (): void {
    $missing = [];

    foreach (closureBagSourceNames() as $class => $names) {
        $allowed = closureBagNames($class);

        foreach (array_diff($names, array_keys($allowed)) as $name) {
            $missing[] = $class.' injects $'.$name;
        }
    }

    expect($missing)->toBe([]);
});

it('knows every class that evaluates closures as a builder', function (): void {
    $unknown = array_filter(array_keys(closureBagSourceNames()), static fn (string $class): bool => ClosureBags::forClass($class, static fn (string $candidate, string $root): bool => is_a($candidate, $root, true)) === null);

    expect(array_values($unknown))->toBe([]);
});

it('keeps every name the registry offers somewhere in the source that injects it', function (): void {
    $literals = [];
    $parser = new ParserFactory()->createForNewestSupportedVersion();

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with((string) $file, '.php') && ! str_contains((string) $file, '/src/PHPStan/')) {
            foreach (new NodeFinder()->findInstanceOf($parser->parse((string) file_get_contents((string) $file)) ?? [], String_::class) as $literal) {
                $literals[$literal->value] = true;
            }
        }
    }

    $offered = array_keys([
        ...ClosureBags::BASE,
        ...array_merge(...array_values(ClosureBags::EXTRAS)),
        ...array_merge(...array_values(ClosureBags::STANDALONE)),
    ]);

    expect(array_values(array_filter($offered, static fn (string $name): bool => ! isset($literals[$name]))))->toBe([]);
});

it('offers the whole bag a component resolves at runtime, and no name it never resolves', function (): void {
    $runtime = array_keys([
        ...ReactiveContext::unavailable()->namedBag(),
        'component' => true,
        'parentRepeaterItemIndex' => true,
        'state' => true,
        'rawState' => true,
    ]);

    expect(array_keys(ClosureBags::BASE))->toEqualCanonicalizing($runtime);
});

it('holds the bag each family builds for a real closure', function (string $class, callable $make): void {
    $builder = $make();
    $bag = (new ReflectionMethod($builder, method_exists($builder, 'evaluationBag') ? 'evaluationBag' : 'bag'))->invoke($builder);

    expect(array_diff(array_keys($bag), array_keys(closureBagNames($class))))->toBe([]);
})->with([
    'a field' => [TextInput::class, fn () => TextInput::make('a')],
    'a select' => [Select::class, fn () => Select::make('a')],
    'an action' => [Action::class, fn () => Action::make('a')],
    'a table' => [Table::class, fn () => Table::make('a')],
    'a form' => [Form::class, fn () => Form::make('/x')],
    'a stat' => [Stat::class, fn () => Stat::make('a')],
    'an entry' => [TextEntry::class, fn () => TextEntry::make('a')],
    'a column' => [TextColumn::class, fn () => TextColumn::make('a')],
    'a column group' => [ColumnGroup::class, fn () => ColumnGroup::make('a')],
]);

it('is touched by nothing a running application loads', function (): void {
    $users = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with((string) $file, '.php') && ! str_contains((string) $file, '/src/PHPStan/') && str_contains((string) file_get_contents((string) $file), 'Oriel\\PHPStan')) {
            $users[] = (string) $file;
        }
    }

    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($users)->toBe([])
        ->and($composer['autoload'])->not->toHaveKey('files')
        ->and($composer['extra']['laravel'])->toBe(['providers' => ['Oriel\\Oriel\\OrielServiceProvider']]);
});

it('lists only real bool setters among those whose answer is not cast', function (): void {
    $classes = array_keys(closureBagSourceNames());
    $stale = [];

    foreach (ClosureBags::UNCAST_BOOL as $root => $methods) {
        foreach ($methods as $method) {
            $takesBool = array_any($classes, static fn (string $class): bool => is_a($class, $root, true) && method_exists($class, $method) && array_any(
                (new ReflectionMethod($class, $method))->getParameters(),
                static fn (ReflectionParameter $parameter): bool => str_contains((string) $parameter->getType(), 'bool') && str_contains((string) $parameter->getType(), 'Closure'),
            ));

            if (! $takesBool) {
                $stale[] = $root.'::'.$method;
            }
        }
    }

    expect($stale)->toBe([]);
});

it('knows every place the source reads a closure answer strictly against a bool', function (): void {
    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $sites = 0;

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! str_ends_with((string) $file, '.php') || str_contains((string) $file, '/src/PHPStan/')) {
            continue;
        }

        foreach (new NodeFinder()->findInstanceOf($parser->parse((string) file_get_contents((string) $file)) ?? [], Node\Expr\BinaryOp::class) as $comparison) {
            if (! $comparison instanceof Node\Expr\BinaryOp\Identical && ! $comparison instanceof Node\Expr\BinaryOp\NotIdentical) {
                continue;
            }

            foreach ([[$comparison->left, $comparison->right], [$comparison->right, $comparison->left]] as [$answer, $literal]) {
                $sites += (int) ($answer instanceof MethodCall && $answer->name instanceof Node\Identifier && str_starts_with($answer->name->name, 'evaluate') && $literal instanceof Node\Expr\ConstFetch && in_array(strtolower($literal->name->toString()), ['true', 'false'], true));
            }
        }
    }

    // A new strict read of a bool answer is a setter that does not cast, so it belongs in
    // ClosureBags::UNCAST_BOOL only where v5 does not cast either. Review it, then move this number.
    // The two left: Table::selectable() (listed) and Form::authorizeSaveUsing(), a callback whose strict true is documented.
    expect($sites)->toBe(2);
});

/** Every builder class under src the rule knows, by the class name its path spells. */
function closureBagBuilderClasses(): array
{
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file->getRealPath();
        $class = 'Oriel\\Oriel\\'.str_replace('/', '\\', substr($path, strlen((string) realpath(__DIR__.'/../../src')) + 1, -4));

        if (str_ends_with($path, '.php') && ! str_contains($path, '/src/PHPStan/') && class_exists($class) && ! (new ReflectionClass($class))->isTrait() && ClosureBags::forClass($class, static fn (string $candidate, string $root): bool => is_a($candidate, $root, true)) !== null) {
            $classes[] = $class;
        }
    }

    return $classes;
}

/** Whether a parameter's native type holds a Closure, alone (`pure`) or beside something else. */
function closureBagParameterKind(ReflectionParameter $parameter): ?string
{
    $type = $parameter->getType();
    $names = $type instanceof ReflectionUnionType ? array_map(static fn (ReflectionNamedType $member): string => $member->getName(), array_filter($type->getTypes(), static fn (ReflectionType $member): bool => $member instanceof ReflectionNamedType)) : ($type instanceof ReflectionNamedType ? [$type->getName()] : []);

    if (! in_array('Closure', $names, true)) {
        return null;
    }

    return array_diff($names, ['Closure', 'null']) === [] ? 'pure' : 'value';
}

it('puts every callback setter of a builder in exactly one of the two lists', function (): void {
    $is = static fn (string $candidate, string $root): bool => is_a($candidate, $root, true);
    $unsorted = [];

    foreach (closureBagBuilderClasses() as $class) {
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->class !== $class || ! array_any($method->getParameters(), static fn (ReflectionParameter $parameter): bool => closureBagParameterKind($parameter) === 'pure')) {
                continue;
            }

            $byName = ClosureBags::lists(ClosureBags::CALLED_BY_NAME, $class, $method->name, $is);
            $byPosition = ClosureBags::lists(ClosureBags::POSITIONAL, $class, $method->name, $is);

            if ($byName === $byPosition) {
                $unsorted[] = $class.'::'.$method->name.($byName ? ' is in both lists' : ' is in neither list');
            }
        }
    }

    expect(closureBagBuilderClasses())->toContain(Table::class, TextColumn::class)
        ->and($unsorted)->toBe([]);
});

it('lists no callback setter that a builder no longer has', function (): void {
    $stale = [];

    foreach (['CALLED_BY_NAME' => ClosureBags::CALLED_BY_NAME, 'POSITIONAL' => ClosureBags::POSITIONAL] as $list => $entries) {
        foreach ($entries as $root => $methods) {
            foreach ($methods as $method) {
                $exists = array_any(closureBagBuilderClasses(), static fn (string $class): bool => is_a($class, $root, true) && method_exists($class, $method) && array_any((new ReflectionMethod($class, $method))->getParameters(), static fn (ReflectionParameter $parameter): bool => closureBagParameterKind($parameter) !== null));

                if (! $exists) {
                    $stale[] = $list.': '.$root.'::'.$method;
                }
            }
        }
    }

    expect($stale)->toBe([]);
});

it('holds every name the action lifecycle and the action call hand the hooks', function (): void {
    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $finder = new NodeFinder;
    $handed = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! str_ends_with((string) $file, '.php') || str_contains((string) $file, '/src/PHPStan/')) {
            continue;
        }

        $ast = $parser->parse((string) file_get_contents((string) $file)) ?? [];
        $keys = static function (Array_ $array) use (&$handed, &$keys): void {
            foreach ($array->items as $item) {
                if ($item->key instanceof String_) {
                    $handed[$item->key->value] = true;
                }

                if ($item->value instanceof Array_) {
                    $keys($item->value);
                }
            }
        };

        foreach ($finder->findInstanceOf($ast, Node\Expr\Assign::class) as $assign) {
            if ($assign->var instanceof Node\Expr\Variable && $assign->var->name === 'named' && $assign->expr instanceof Array_) {
                $keys($assign->expr);
            }

            if ($assign->var instanceof Node\Expr\ArrayDimFetch && $assign->var->var instanceof Node\Expr\Variable && $assign->var->var->name === 'named' && $assign->var->dim instanceof String_) {
                $handed[$assign->var->dim->value] = true;
            }
        }

        foreach ($finder->findInstanceOf($ast, Node\Arg::class) as $arg) {
            if ($arg->name?->name === 'named' && $arg->value instanceof Array_) {
                $keys($arg->value);
            }
        }
    }

    expect($handed)->not->toBe([])
        ->and(array_values(array_diff(array_keys($handed), array_keys(closureBagNames(Action::class)))))->toBe([]);
});

it('holds the names the table hands a column search closure, which the column never evaluates itself', function (): void {
    $handed = [];
    $parser = new ParserFactory()->createForNewestSupportedVersion();

    foreach (new NodeFinder()->findInstanceOf($parser->parse((string) file_get_contents(__DIR__.'/../../src/Schema/Components/Table/Concerns/CanSearchRecords.php')) ?? [], MethodCall::class) as $call) {
        $first = $call->getArgs()[0]->value ?? null;
        $named = $call->getArgs()[1]->value ?? null;

        if ($call->name instanceof Node\Identifier && str_starts_with($call->name->name, 'evaluate') && $first instanceof MethodCall && $first->name instanceof Node\Identifier && $first->name->name === 'searchQueryClosure' && $named instanceof Array_) {
            array_push($handed, ...array_map(static fn (Node\ArrayItem $item): string => $item->key instanceof String_ ? $item->key->value : '', $named->items));
        }
    }

    expect($handed)->not->toBe([])
        ->and(array_values(array_diff($handed, array_keys(closureBagNames(TextColumn::class)))))->toBe([]);
});
