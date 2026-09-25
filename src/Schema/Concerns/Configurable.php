<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\ComponentConfiguration;

/**
 * Global configuration for a builder type. A closure registered with configureUsing() runs inside
 * make(), after the type's construction sugar, so a fluent setter chained after make() still
 * overrides a global default. A closure on a base type reaches every subclass, ancestors first and
 * the instance's own class last, as in v5. These closures run at build time and never reach the
 * wire.
 */
trait Configurable
{
    public static function configureUsing(Closure $callback): void
    {
        ComponentConfiguration::register(static::class, $callback);
    }

    public static function flushConfiguration(): void
    {
        ComponentConfiguration::flush();
    }

    /** Applies every closure registered for this instance's class hierarchy, ancestors first. */
    protected function configure(): void
    {
        $hierarchy = [...array_reverse(class_parents(static::class) ?: []), static::class];

        foreach ($hierarchy as $class) {
            foreach (ComponentConfiguration::for($class) as $callback) {
                $callback($this);
            }
        }
    }
}
