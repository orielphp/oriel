<?php

declare(strict_types=1);

/*
 * Lists, by reflection, every method under src/ that PHP accepts #[\Override] on, and with --apply
 * writes the attribute on its own line above each one that lacks it (after the docblock, before
 * any other attribute). A method counts when it overrides a non-private parent method, implements
 * an interface method, or implements an abstract trait method. A constructor counts only where its
 * prototype is abstract or an interface's, since PHP rejects the attribute over a concrete parent
 * constructor. Excluded and reported: a class method that replaces a concrete trait method (PHP
 * sees no parent method there), and every method declared in a trait (whether it overrides depends
 * on the using class, which reflection on the trait cannot see).
 *
 *   php8.5 dev/override-census.php [--apply] [--list]
 */

namespace Oriel\Oriel\Dev\OverrideCensus;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

require dirname(__DIR__).'/vendor/autoload.php';

/** @return list<string> */
function traitNames(ReflectionClass $class): array
{
    $names = [];

    foreach ($class->getTraits() as $trait) {
        $names = [...$names, $trait->getName(), ...traitNames($trait)];
    }

    return $names;
}

/**
 * @param  ReflectionClass<object>|false  $parent
 * @param  list<ReflectionClass<object>>  $interfaces
 * @param  list<string>  $traits
 */
function kind(string $name, bool $prototyped, ReflectionClass|false $parent, array $interfaces, array $traits): ?string
{

    if ($parent !== false && $parent->hasMethod($name) && ! $parent->getMethod($name)->isPrivate()) {
        if ($name !== '__construct' || $prototyped) {
            return 'parent';
        }
    }

    foreach ($interfaces as $interface) {
        if ($interface->hasMethod($name)) {
            return 'interface';
        }
    }

    $concrete = false;

    foreach ($traits as $trait) {
        $declared = new ReflectionClass($trait);

        if (! $declared->hasMethod($name) || $declared->getMethod($name)->getDeclaringClass()->getName() !== $trait) {
            continue;
        }

        if ($declared->getMethod($name)->isAbstract()) {
            return 'abstract trait';
        }

        $concrete = true;
    }

    return $concrete ? 'excluded: replaces a concrete trait method' : null;
}

$apply = in_array('--apply', $argv, true);
$list = in_array('--list', $argv, true);
$root = dirname(__DIR__);
$parser = new ParserFactory()->createForHostVersion();
$finder = new NodeFinder;
$counts = [];
$sites = [];
$traitMethods = 0;

$files = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/src")));
ksort($files);

foreach ($files as $path => $file) {
    if (! str_ends_with($path, '.php')) {
        continue;
    }

    $ast = $parser->parse((string) file_get_contents($path)) ?? [];
    $traverser = new NodeTraverser(new NameResolver);
    $ast = $traverser->traverse($ast);

    foreach ($finder->findInstanceOf($ast, Node\Stmt\ClassLike::class) as $node) {
        if ($node instanceof Node\Stmt\Trait_) {
            $traitMethods += count($node->getMethods());

            continue;
        }

        if ($node->namespacedName === null) {
            assert($node instanceof Node\Stmt\Class_);
            $label = 'anonymous@'.str_replace("{$root}/", '', $path).':'.$node->getStartLine();
            $parent = $node->extends === null ? false : new ReflectionClass($node->extends->toString());
            $interfaces = array_map(fn (Node\Name $name): ReflectionClass => new ReflectionClass($name->toString()), $node->implements);
            $judge = fn (string $name): ?string => kind($name, $parent !== false && $parent->hasMethod($name) && $parent->getMethod($name)->isAbstract(), $parent, $interfaces, []);
        } else {
            $class = new ReflectionClass($node->namespacedName->toString());
            $label = $class->getName();
            $judge = fn (string $name): ?string => kind($name, $class->getMethod($name)->hasPrototype(), $class->getParentClass(), array_values($class->getInterfaces()), traitNames($class));
        }

        foreach ($node->getMethods() as $methodNode) {
            $kind = $judge($methodNode->name->toString());

            if ($kind === null) {
                continue;
            }

            $marked = false;

            foreach ($methodNode->attrGroups as $group) {
                foreach ($group->attrs as $attribute) {
                    $marked = $marked || $attribute->name->toString() === 'Override';
                }
            }

            $counts[$kind][$marked ? 'marked' : 'unmarked'] = ($counts[$kind][$marked ? 'marked' : 'unmarked'] ?? 0) + 1;

            if (! str_starts_with($kind, 'excluded')) {
                $sites[] = ['path' => $path, 'line' => $methodNode->getStartLine(), 'name' => $label.'::'.$methodNode->name->toString(), 'kind' => $kind, 'marked' => $marked];
            }

            if ($list) {
                echo str_replace("{$root}/", '', $path).':'.$methodNode->getStartLine().' '.$label.'::'.$methodNode->name->toString()." {$kind}".($marked ? ' (marked)' : '')."\n";
            }
        }
    }
}

ksort($counts);

foreach ($counts as $kind => $count) {
    printf("%-45s %4d (%d marked)\n", $kind, array_sum($count), $count['marked'] ?? 0);
}

printf("%-45s %4d\n", 'sites (parent + interface + abstract trait)', count($sites));
printf("%-45s %4d\n", 'methods declared in traits (out of scope)', $traitMethods);

if (! $apply) {
    return;
}

$byFile = [];

foreach ($sites as $site) {
    if (! $site['marked']) {
        $byFile[$site['path']][] = $site['line'];
    }
}

foreach ($byFile as $path => $lines) {
    $source = explode("\n", (string) file_get_contents($path));
    rsort($lines);

    foreach ($lines as $line) {
        preg_match('/^\s*/', $source[$line - 1], $indent);
        array_splice($source, $line - 1, 0, [$indent[0].'#[\Override]']);
    }

    file_put_contents($path, implode("\n", $source));
}

printf("applied %d sites in %d files\n", array_sum(array_map(count(...), $byFile)), count($byFile));
