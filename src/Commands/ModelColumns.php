<?php

declare(strict_types=1);

namespace Oriel\Oriel\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;
use RuntimeException;

/**
 * What `--generate` reads of a model's table, through the schema builder and nothing else.
 *
 * @internal
 */
final class ModelColumns
{
    private function __construct(
        public readonly string $name,
        /** boolean, date, datetime, time, integer, decimal, text, string, enum, json or binary */
        public readonly string $kind,
        public readonly bool $nullable,
        public readonly ?int $length,
        /** @var class-string|array<string, string>|null an enum's class, or the column's own values */
        public readonly string|array|null $options,
        /** @var array{name: string, title: string}|null the BelongsTo behind a `*_id` column */
        public readonly ?array $relation,
        public readonly bool $isKey,
        /** Whether the database or Eloquent fills it: the key, a generated column or a timestamp. */
        public readonly bool $isManaged,
        public readonly bool $isHidden,
        public readonly bool $isPassword,
        public readonly bool $isToken,
    ) {}

    /** @return list<self> */
    public static function of(Model $model): array
    {
        $columns = Schema::connection($model->getConnectionName())->getColumns($model->getTable());

        if ($columns === []) {
            throw new RuntimeException(sprintf('There is no "%s" table to generate from. Run its migration first.', $model->getTable()));
        }

        $casts = $model->getCasts();
        $managed = [$model->getCreatedAtColumn(), $model->getUpdatedAtColumn(), 'deleted_at'];

        return array_map(static function (array $column) use ($model, $casts, $managed): self {
            $name = $column['name'];
            $cast = $casts[$name] ?? null;
            $cast = is_string($cast) ? $cast : null;
            $isKey = $name === $model->getKeyName();
            $options = self::options($column['type'], $cast);

            return new self(
                name: $name,
                kind: $options === null ? self::kind(strtolower($column['type_name']), strtolower($column['type']), $cast) : 'enum',
                nullable: $column['nullable'],
                length: preg_match('/char\((\d+)\)/i', $column['type'], $matches) === 1 ? (int) $matches[1] : null,
                options: $options,
                relation: str_ends_with($name, '_id') ? self::relation($model, $name) : null,
                isKey: $isKey,
                isManaged: $isKey || $column['auto_increment'] || $column['generation'] !== null || in_array($name, $managed, true),
                isHidden: in_array($name, $model->getHidden(), true),
                isPassword: str_contains($name, 'password') || $cast === 'hashed',
                isToken: str_ends_with($name, '_token'),
            );
        }, $columns);
    }

    public function isImage(): bool
    {
        return $this->kind === 'string' && preg_match('/(^|_)image($|_)/', $this->name) === 1;
    }

    /**
     * The relation a method of the model's own declares. Framework methods are never called: a
     * `restore_id` column must not run restore().
     *
     * @return Relation<Model, Model, mixed>|null
     */
    public static function invoke(Model $model, string $method): ?Relation
    {
        if (! method_exists($model, $method)) {
            return null;
        }

        $reflection = new ReflectionMethod($model, $method);
        $type = $reflection->getReturnType();

        if (! $reflection->isPublic() || $reflection->isStatic() || $reflection->getNumberOfRequiredParameters() > 0
            || str_contains(str_replace('\\', '/', (string) $reflection->getFileName()), '/Illuminate/')
            || ($type instanceof ReflectionNamedType && ! is_a($type->getName(), Relation::class, true))) {
            return null;
        }

        $relation = $model->{$method}();

        return $relation instanceof Relation ? $relation : null;
    }

    /** @return array{name: string, title: string}|null */
    private static function relation(Model $model, string $column): ?array
    {
        $name = Str::camel(Str::beforeLast($column, '_id'));
        $relation = self::invoke($model, $name);

        if (! $relation instanceof BelongsTo || $relation instanceof MorphTo || $relation->getForeignKeyName() !== $column) {
            return null;
        }

        $related = $relation->getRelated();
        $columns = Schema::connection($related->getConnectionName())->getColumnListing($related->getTable());
        $titles = array_values(array_intersect(['name', 'title'], $columns));

        return ['name' => $name, 'title' => $titles[0] ?? $related->getKeyName()];
    }

    /** @return class-string|array<string, string>|null */
    private static function options(string $type, ?string $cast): string|array|null
    {
        if ($cast !== null && enum_exists($cast)) {
            return $cast;
        }

        if (preg_match('/^enum\((.*)\)$/i', $type, $matches) !== 1) {
            return null;
        }

        $options = [];

        foreach (str_getcsv($matches[1], ',', "'", '') as $value) {
            $options[(string) $value] = Str::headline((string) $value);
        }

        return $options;
    }

    private static function kind(string $typeName, string $type, ?string $cast): string
    {
        $cast = $cast === null ? '' : Str::before($cast, ':');

        return match (true) {
            in_array($cast, ['boolean', 'bool'], true), in_array($typeName, ['boolean', 'bool', 'bit'], true), $type === 'tinyint(1)' => 'boolean',
            in_array($cast, ['array', 'json', 'object', 'collection'], true), in_array($typeName, ['json', 'jsonb'], true) => 'json',
            in_array($cast, ['date', 'immutable_date'], true), $typeName === 'date' => 'date',
            in_array($cast, ['datetime', 'immutable_datetime'], true), str_starts_with($typeName, 'datetime'), str_starts_with($typeName, 'timestamp') => 'datetime',
            in_array($typeName, ['time', 'timetz'], true) => 'time',
            preg_match('/^(tiny|small|medium|big)?int(eger|2|4|8)?$/', $typeName) === 1 => 'integer',
            in_array($typeName, ['decimal', 'numeric', 'float', 'float4', 'float8', 'double', 'real', 'money'], true) => 'decimal',
            str_contains($typeName, 'text'), str_contains($type, '(max)') => 'text',
            str_contains($typeName, 'blob'), str_contains($typeName, 'binary'), $typeName === 'bytea' => 'binary',
            default => 'string',
        };
    }
}
