<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Yaml\Yaml;

/*
 * The agent skills Laravel Boost installs into an application (ADR-0183). Boost copies each
 * directory under resources/boost/skills, so these prove that what an agent reads there names
 * things that exist. Nothing here runs Boost.
 */

/** @return array<string, string> the skill's directory by its name */
function boostSkills(): array
{
    $skills = [];

    foreach (glob(__DIR__.'/../resources/boost/skills/*', GLOB_ONLYDIR) ?: [] as $directory) {
        $skills[basename($directory)] = $directory;
    }

    return $skills;
}

/** @return array<string, string> markdown by path relative to resources/boost/skills */
function boostMarkdown(): array
{
    $files = [];

    foreach (boostSkills() as $name => $directory) {
        foreach ([...glob($directory.'/*.md') ?: [], ...glob($directory.'/references/*.md') ?: []] as $path) {
            $files[$name.substr($path, strlen($directory))] = (string) file_get_contents($path);
        }
    }

    return $files;
}

function boostShortName(string $class): string
{
    return substr($class, (int) strrpos($class, '\\') + 1);
}

/** @return array<string, class-string> the Oriel classes a file names in full, by short name */
function boostClasses(string $markdown): array
{
    preg_match_all('/Oriel\\\\Oriel(?:\\\\[A-Z][A-Za-z0-9]*)+/', $markdown, $matches);
    $classes = [];

    foreach ($matches[0] as $class) {
        $classes[boostShortName($class)] = $class;
    }

    return $classes;
}

/**
 * Every Oriel class any skill file names, and the application's example classes (`class
 * ProjectResource extends Resource`) as the Oriel class they extend.
 *
 * @return array<string, class-string>
 */
function boostKnownClasses(): array
{
    $all = implode("\n", boostMarkdown());
    $classes = boostClasses($all);
    preg_match_all('/^class (\w+) extends (\w+)/m', $all, $declared, PREG_SET_ORDER);

    foreach ($declared as [, $name, $parent]) {
        if (isset($classes[$parent])) {
            $classes[$name] = $classes[$parent];
        }
    }

    return $classes;
}

/** Laravel's and the application's own names, which the skills mention beside Oriel's. */
const BOOST_NOT_ORIEL = ['HandleInertiaRequests::share', 'Route::get', 'post()', 'put()', 'delete()', 'boot()'];

function boostExists(string $class): bool
{
    return class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class);
}

/**
 * Every method, constant and property a file names on an Oriel class, checked against it. Code
 * blocks are parsed, so a chain is followed by its declared return types and stops where the type
 * is unknown. Inline code is checked by name against the classes the skills name.
 *
 * @return list<string>
 */
function boostUnknownMembers(string $markdown): array
{
    $classes = boostKnownClasses();
    $unknown = [];

    preg_match_all('/^```php[^\n]*\n(.*?)^```/ms', $markdown, $fences);
    $parser = (new ParserFactory)->createForHostVersion();
    $finder = new NodeFinder;

    foreach ($fences[1] as $code) {
        $traverser = new NodeTraverser(new NameResolver);
        $nodes = $traverser->traverse($parser->parse(str_starts_with($code, '<?php') ? $code : "<?php\n".$code) ?? []);

        /** @var array<string, string> $variables */
        $variables = [];

        foreach ($finder->findInstanceOf($nodes, Node\Param::class) as $param) {
            if ($param->type instanceof Node\Name && $param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
                $variables[$param->var->name] = $param->type->toString();
            }
        }

        foreach ($finder->findInstanceOf($nodes, Node\Stmt\Class_::class) as $class) {
            $parent = $class->extends?->toString();

            if ($parent === null || ! str_starts_with($parent, 'Oriel\\') || ! boostExists($parent)) {
                continue;
            }

            $variables['this'] = $parent;

            foreach ($class->getMethods() as $method) {
                if (! method_exists($parent, $method->name->toString())) {
                    $unknown[] = "{$parent}::{$method->name}() overridden";
                }
            }

            foreach ($class->getProperties() as $property) {
                foreach ($property->props as $item) {
                    if (! property_exists($parent, $item->name->toString())) {
                        $unknown[] = "{$parent}::\${$item->name}";
                    }
                }
            }
        }

        $typeOf = function (Node\Expr $expr) use (&$typeOf, &$unknown, $variables): ?string {
            if ($expr instanceof Node\Expr\Variable) {
                $type = is_string($expr->name) ? ($variables[$expr->name] ?? null) : null;

                return $type !== null && str_starts_with($type, 'Oriel\\') ? $type : null;
            }

            if ($expr instanceof Node\Expr\New_) {
                return $expr->class instanceof Node\Name ? $expr->class->toString() : null;
            }

            if ($expr instanceof Node\Expr\StaticCall && $expr->class instanceof Node\Name) {
                $class = $expr->class->toString();
                $class = in_array($class, ['self', 'static', 'parent'], true) ? ($variables['this'] ?? null) : $class;
            } elseif ($expr instanceof Node\Expr\MethodCall) {
                $class = $typeOf($expr->var);
            } else {
                return null;
            }

            if ($class === null || ! str_starts_with($class, 'Oriel\\') || ! $expr->name instanceof Node\Identifier || ! boostExists($class)) {
                return null;
            }

            $method = $expr->name->toString();

            if (! method_exists($class, $method)) {
                $unknown[] = "{$class}::{$method}()";

                return null;
            }

            $return = (new ReflectionMethod($class, $method))->getReturnType();

            if (! $return instanceof ReflectionNamedType) {
                return null;
            }

            return match ($return->getName()) {
                'static', 'self' => $class,
                default => $return->isBuiltin() ? null : $return->getName(),
            };
        };

        foreach ($finder->find($nodes, fn (Node $node): bool => $node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\StaticCall) as $call) {
            /** @var Node\Expr\MethodCall|Node\Expr\StaticCall $call */
            $typeOf($call);
        }
    }

    $prose = (string) preg_replace('/^```.*?^```/ms', '', $markdown);
    preg_match_all('/`([^`\n]+)`/', $prose, $spans);

    foreach ($spans[1] as $span) {
        preg_match_all('/\b([A-Z][A-Za-z0-9]*)::(\$?\w+)(\()?/', $span, $static, PREG_SET_ORDER);

        foreach ($static as $match) {
            [, $short, $member] = $match;
            $class = $classes[$short] ?? null;

            $exists = $class !== null && boostExists($class) && match (true) {
                isset($match[3]) => method_exists($class, $member),
                str_starts_with($member, '$') => property_exists($class, substr($member, 1)),
                default => $member === 'class' || defined("{$class}::{$member}"),
            };

            if (! $exists && ! in_array($match[0], BOOST_NOT_ORIEL, true) && ! in_array("{$short}::{$member}", BOOST_NOT_ORIEL, true)) {
                $unknown[] = "{$short}::{$member}";
            }
        }

        // A bare name such as `recordActions()` or `->live()` belongs to a class the skills name.
        preg_match_all('/(?<![\w:\\\\$])(?:->)?([a-z]\w*)\(/', $span, $bare);

        foreach ($bare[1] as $method) {
            $known = function_exists($method)
                || in_array("{$method}()", BOOST_NOT_ORIEL, true)
                || TestResponse::hasMacro($method)
                || array_any($classes, fn (string $class): bool => method_exists($class, $method));

            if (! $known) {
                $unknown[] = "{$method}()";
            }
        }
    }

    return $unknown;
}

it('ships the development skill', function (): void {
    expect(boostSkills())->toHaveKey('oriel-development');
});

it('gives every skill the frontmatter Boost needs', function (string $name): void {
    $directory = boostSkills()[$name];

    expect($directory.'/SKILL.md')->toBeFile();
    preg_match('/\A---\n(.*?)\n---\n/s', (string) file_get_contents($directory.'/SKILL.md'), $matches);
    $frontmatter = Yaml::parse($matches[1] ?? '');

    expect($frontmatter)->toHaveKeys(['name', 'description'])
        ->and($frontmatter['name'])->toBe($name)
        ->and($frontmatter['description'])->toBeString()->not->toBeEmpty()
        // SkillWriter::isValidSkillName(), Boost 2.11.
        ->and($name)->not->toContain('..', '/', '\\', "\0")
        ->and(trim($name, ". \t\n\r\0\x0B"))->not->toBeEmpty();
})->with(fn (): array => array_keys(boostSkills()));

it('points at reference files that exist, and at every one', function (string $name): void {
    $directory = boostSkills()[$name];
    preg_match_all('/\]\((references\/[\w.-]+)\)/', (string) file_get_contents($directory.'/SKILL.md'), $matches);
    $files = array_map(fn (string $path): string => 'references/'.basename($path), glob($directory.'/references/*') ?: []);

    expect(array_values(array_unique($matches[1])))->toEqualCanonicalizing($files);
})->with(fn (): array => array_keys(boostSkills()));

it('names only Oriel classes and members that exist', function (): void {
    $unknown = [];

    foreach (boostMarkdown() as $file => $markdown) {
        preg_match_all('/Oriel\\\\Oriel(?:\\\\[A-Z][A-Za-z0-9]*)+/', $markdown, $matches);

        foreach (array_unique($matches[0]) as $class) {
            // A namespace named on its own is a directory.
            if (! boostExists($class) && ! is_dir(__DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen('Oriel\\Oriel\\'))))) {
                $unknown[] = "{$file}: {$class}";
            }
        }

        foreach (boostUnknownMembers($markdown) as $member) {
            $unknown[] = "{$file}: {$member}";
        }
    }

    expect(boostMarkdown())->not->toBeEmpty()->and($unknown)->toBe([]);
});

it('links only documentation pages in the navigation, and no repository path', function (): void {
    $navigation = (string) file_get_contents(docsPath('docs.json'));
    $broken = [];

    foreach (boostMarkdown() as $file => $markdown) {
        preg_match_all('#https://oriel\.mintlify\.site/([\w./-]*[\w-])#', $markdown, $matches);

        foreach ($matches[1] as $page) {
            if ($page !== 'llms.txt' && ! str_contains($navigation, '"'.preg_replace('/\.md$/', '', $page).'"')) {
                $broken[] = "{$file}: {$page}";
            }
        }

        // /docs is not in the installed package.
        if (preg_match('#\]\((?!https://|references/)[^)]*\)|(?<![\w.])(?:\.\./|docs/)#', $markdown, $match)) {
            $broken[] = "{$file}: {$match[0]}";
        }
    }

    expect($broken)->toBe([]);
});

it('ships the skills in the Composer archive as data only', function (): void {
    $attributes = (string) file_get_contents(__DIR__.'/../.gitattributes');
    $scripts = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../resources/boost', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/\.(php\d?|phar|phtml)$/i', $file->getFilename())) {
            $scripts[] = $file->getFilename();
        }
    }

    expect($attributes)->not->toMatch('#^/?resources\S*\s+export-ignore#m')
        ->and($scripts)->toBe([]);
});
