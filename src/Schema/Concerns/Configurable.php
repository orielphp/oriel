<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\ComponentConfiguration;

/**
 * Global configuration for a builder type (ADR-0013).
 *
 * A closure registered with configureUsing() is applied inside make(), after
 * the type's construction sugar and before the instance is returned, so a
 * per-instance fluent setter chained after make() still overrides a global
 * default. Application is hierarchy aware: a closure registered on a base type
 * reaches every subclass, applied ancestors first and the instance's own class
 * last, matching Filament's verified semantics.
 *
 * These closures run in PHP at build time and never reach the wire.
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

    /**
     * Applies every registered closure for this instance's class hierarchy,
     * ancestors first and the instance's own class last.
     */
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
