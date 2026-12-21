<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Closure;
use Illuminate\Container\Container;
use InvalidArgumentException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use ReflectionFunction;
use ReflectionNamedType;
use RuntimeException;

/**
 * The typed render hook registry, v5's `FilamentView::registerRenderHook()` with one difference: a
 * hook returns nodes, never markup. A package registers from a service provider's `boot()`, and
 * the page or the table it does not own draws the nodes where the hook names.
 *
 * It lives in the container as `ComponentConfiguration` does: a singleton collects what the
 * providers register while the application boots, and afterwards every lifecycle (a request, an
 * Octane request, a queued job) works on a scoped clone, so a registration made during a request
 * ends with it.
 */
final class OrielView
{
    /** The container key of the scoped clone, bound by `OrielServiceProvider`. */
    public const string SCOPED = 'oriel.view';

    /** @var array<string, list<array{0: Closure, 1: list<class-string>}>> */
    private array $hooks = [];

    /**
     * @param  class-string|list<class-string>|null  $scopes  Page or resource classes the hook is limited to.
     */
    public static function registerRenderHook(PanelsRenderHook|TablesRenderHook $name, Closure $hook, string|array|null $scopes = null): void
    {
        $scopes = (array) $scopes;

        foreach ($scopes as $scope) {
            if (! class_exists($scope)) {
                throw new InvalidArgumentException(sprintf('The render hook "%s" is scoped to "%s", which is not a class. Scope a hook to page or resource classes.', $name->value, $scope));
            }
        }

        self::current()->hooks[$name->value][] = [$hook, $scopes];
    }

    /** Clears every registration of the current lifecycle, or the boot-time ones before boot. For tests. */
    public static function flushRenderHooks(): void
    {
        self::current()->hooks = [];
    }

    /**
     * The nodes every hook registered on $name returns for $page, in registration order.
     *
     * @internal
     *
     * @param  array<string, mixed>  $named  What a closure may ask for beside the page: `table`, `record`, `relationManager`.
     * @return list<Component>
     */
    public static function nodes(PanelsRenderHook|TablesRenderHook $name, Page $page, array $named = []): array
    {
        $nodes = [];
        $manager = $named['relationManager'] ?? null;
        $manager = is_string($manager) && class_exists($manager) ? $manager : null;

        foreach (self::current()->hooks[$name->value] ?? [] as [$hook, $scopes]) {
            if ($scopes !== [] && ! self::scoped($page, $scopes, $manager)) {
                continue;
            }

            $returned = self::call($hook, ['page' => $page, ...$named]);

            foreach ($returned === null ? [] : ($returned instanceof Component || ! is_array($returned) ? [$returned] : $returned) as $node) {
                $nodes[] = $node instanceof Component ? $node : throw new RuntimeException(sprintf(
                    'A render hook on "%s" returned %s. A render hook returns Oriel nodes, a Component or a list of them, or null for none. It never returns markup, which the wire does not carry.',
                    $name->value,
                    get_debug_type($node),
                ));
            }
        }

        return $nodes;
    }

    /**
     * Calls the hook with the parameters it names: by name, or by the class of a value it holds
     * (`Page $page`, `Table $table`, a record's model class), then a declared default or null.
     *
     * @param  array<string, mixed>  $named
     */
    private static function call(Closure $hook, array $named): mixed
    {
        $arguments = [];

        foreach (new ReflectionFunction($hook)->getParameters() as $parameter) {
            $type = $parameter->getType();
            $typed = $type instanceof ReflectionNamedType && ! $type->isBuiltin()
                ? array_find($named, static fn (mixed $value): bool => $value instanceof ($type->getName()))
                : null;

            $arguments[] = match (true) {
                array_key_exists($parameter->getName(), $named) => $named[$parameter->getName()],
                $typed !== null => $typed,
                $parameter->isDefaultValueAvailable() => $parameter->getDefaultValue(),
                $type === null || $type->allowsNull() => null,
                default => throw new InvalidArgumentException(sprintf('A render hook asks for $%s, which it is not given. A hook receives $page, $table on a table hook, $relationManager on a manager hook and $record on a record page.', $parameter->getName())),
            };
        }

        return $hook(...$arguments);
    }

    /** Whether a hook on $name is registered for $page, which runs no closure. @internal */
    public static function matches(PanelsRenderHook $name, Page $page): bool
    {
        return array_any(self::current()->hooks[$name->value] ?? [], static fn (array $entry): bool => $entry[1] === [] || self::scoped($page, $entry[1]));
    }

    /** Whether any table or relation manager hook is registered, so a page with none walks no table. @internal */
    public static function hasTableHooks(): bool
    {
        return array_any(array_keys(self::current()->hooks), static fn (string $name): bool => str_starts_with($name, 'table.') || str_starts_with($name, 'resource.relation-manager.') || str_contains($name, '.tabs.'));
    }

    /**
     * @param  list<class-string>  $scopes
     * @param  class-string|null  $manager
     */
    private static function scoped(Page $page, array $scopes, ?string $manager = null): bool
    {
        $resource = $page->renderHookResource();

        return array_any($scopes, static fn (string $scope): bool => $page instanceof $scope || ($resource !== null && is_a($resource, $scope, true)) || ($manager !== null && is_a($manager, $scope, true)));
    }

    private static function current(): self
    {
        $container = Container::getInstance();

        $scoped = $container->resolved(self::SCOPED) ? $container->make(self::SCOPED) : null;

        if ($scoped instanceof self) {
            return $scoped;
        }

        $container->singletonIf(self::class);

        return $container->make(self::class);
    }
}
