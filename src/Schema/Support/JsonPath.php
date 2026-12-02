<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** A dot path into a JSON-cast attribute, in Laravel's `->` arrow form. */
final class JsonPath
{
    /**
     * Only the built-in JSON casts: a custom cast class (AsArrayObject, AsCollection, a Castable)
     * cannot be recognised by hasCast(), so such a column stays display-only.
     */
    public const array CAST_TYPES = ['array', 'json', 'object', 'collection'];

    /** The arrow form of a dot path whose head is a JSON-cast attribute; any other head is refused, naming the declaration. */
    public static function arrow(Model $model, string $path, string $context): string
    {
        $head = explode('.', $path, 2)[0];

        if (! $model->hasCast($head, self::CAST_TYPES)) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" is a dot path whose head "%s" is neither a relation nor a JSON-cast attribute on %s, so it cannot compile to SQL. Its leading segment must name a real relation, or a JSON-cast column, on %s.',
                $context,
                $path,
                $head,
                $model::class,
                $model::class,
            ));
        }

        return str_replace('.', '->', $path);
    }
}
