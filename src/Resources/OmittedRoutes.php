<?php

declare(strict_types=1);

namespace Oriel\Oriel\Resources;

use InvalidArgumentException;

/**
 * The `except` list of routes(): mutation routes an application that draws no action for them
 * leaves unbound, so no URL answers for an action that was never offered. An unknown name is a
 * typo, refused at registration rather than silently leaving the route bound.
 */
final class OmittedRoutes
{
    /**
     * @param  array<mixed>  $except
     * @param  list<string>  $known
     */
    public static function assertKnown(string $owner, array $except, array $known): void
    {
        $unknown = array_filter($except, static fn (mixed $name): bool => ! is_string($name) || ! in_array($name, $known, true));

        if ($unknown === []) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            '%s::routes() cannot leave out "%s"; the routes it can leave unbound are "%s".',
            $owner,
            implode('", "', array_map(static fn (mixed $name): string => is_scalar($name) ? (string) $name : get_debug_type($name), $unknown)),
            implode('", "', $known),
        ));
    }
}
