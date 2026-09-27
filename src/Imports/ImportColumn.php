<?php

declare(strict_types=1);

namespace Oriel\Oriel\Imports;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Support\NumberCast;

/**
 * v5's ImportColumn: one attribute an importer writes, the file header it is read from, and how the
 * cell is cast, validated and written (a plain attribute, a BelongsTo, or a BelongsToMany).
 */
class ImportColumn
{
    use EvaluatesClosures;

    public readonly string $name;

    private string|Closure|null $label = null;

    private bool|Closure $isMappingRequired = false;

    private bool|Closure $isMappingRequiredForNewRecordsOnly = false;

    private int|Closure|null $decimalPlaces = null;

    private bool|Closure $isNumeric = false;

    private bool|Closure $isBoolean = false;

    private bool|Closure $isBlankStateIgnored = false;

    private string|Closure|null $arraySeparator = null;

    /** @var array<string>|Closure */
    private array|Closure $guesses = [];

    private ?Closure $fillRecordUsing = null;

    private ?Closure $saveRelationshipsUsing = null;

    private ?Closure $castStateUsing = null;

    /** @var array<mixed>|Closure */
    private array|Closure $dataValidationRules = [];

    /** @var array<mixed>|Closure */
    private array|Closure $nestedRecursiveDataValidationRules = [];

    private ?Importer $importer = null;

    /** Null until set, so an empty set can still suppress the enum's cases. */
    private mixed $examples = null;

    private string|Closure|null $enum = null;

    private string|Closure|null $exampleHeader = null;

    private string|Closure|null $relationship = null;

    /** @var string|array<string>|Closure|null */
    private string|array|Closure|null $resolveRelationshipUsing = null;

    /** @var array<string, Model|Collection<int, Model>|null> */
    private array $resolvedRelatedRecords = [];

    private string|Closure|null $validationAttribute = null;

    private string|Closure|null $helperText = null;

    private bool|Closure $isSensitive = false;

    final public function __construct(string $name)
    {
        if ($name === '') {
            throw new InvalidArgumentException('An import column needs a name, passed to make().');
        }

        $this->name = $name;
    }

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string|Closure|null $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function example(mixed $example): static
    {
        return $this->examples($example);
    }

    /** A lone value is wrapped, null included, so example(null) lists nothing, as in v5. */
    public function examples(mixed $examples): static
    {
        $this->examples = is_array($examples) || $examples instanceof Closure ? $examples : Arr::wrap($examples);

        return $this;
    }

    /**
     * v5's enum(): a backed enum's values validate the cell and become its examples. The cell is
     * written as read; turning it into a case is the model's cast.
     *
     * @param  class-string<BackedEnum>|Closure|null  $enum
     */
    public function enum(string|Closure|null $enum): static
    {
        $this->enum = $enum;

        return $this;
    }

    public function exampleHeader(string|Closure|null $header): static
    {
        $this->exampleHeader = $header;

        return $this;
    }

    public function requiredMapping(bool|Closure $condition = true): static
    {
        $this->isMappingRequired = $condition;

        return $this;
    }

    public function requiredMappingForNewRecordsOnly(bool|Closure $condition = true): static
    {
        $this->isMappingRequiredForNewRecordsOnly = $condition;

        return $this;
    }

    public function numeric(bool|Closure $condition = true, int|Closure|null $decimalPlaces = null): static
    {
        $this->isNumeric = $condition;
        $this->decimalPlaces = $decimalPlaces;

        return $this;
    }

    public function integer(bool|Closure $condition = true): static
    {
        return $this->numeric($condition, decimalPlaces: 0);
    }

    public function boolean(bool|Closure $condition = true): static
    {
        $this->isBoolean = $condition;

        return $this;
    }

    public function helperText(string|Closure|null $text): static
    {
        $this->helperText = $text;

        return $this;
    }

    public function ignoreBlankState(bool|Closure $condition = true): static
    {
        $this->isBlankStateIgnored = $condition;

        return $this;
    }

    /** @param  array<mixed>|Closure  $rules */
    public function rules(array|Closure $rules): static
    {
        $this->dataValidationRules = $rules;

        return $this;
    }

    /** @param  array<mixed>|Closure  $rules */
    public function nestedRecursiveRules(array|Closure $rules): static
    {
        $this->nestedRecursiveDataValidationRules = $rules;

        return $this;
    }

    public function array(string|Closure|null $separator = ','): static
    {
        return $this->multiple($separator);
    }

    public function multiple(string|Closure|null $separator = ','): static
    {
        $this->arraySeparator = $separator;

        return $this;
    }

    /** @param  array<string>|Closure  $guesses */
    public function guess(array|Closure $guesses): static
    {
        $this->guesses = $guesses;

        return $this;
    }

    public function castStateUsing(?Closure $callback): static
    {
        $this->castStateUsing = $callback;

        return $this;
    }

    public function fillRecordUsing(?Closure $callback): static
    {
        $this->fillRecordUsing = $callback;

        return $this;
    }

    public function saveRelationshipsUsing(?Closure $callback): static
    {
        $this->saveRelationshipsUsing = $callback;

        return $this;
    }

    /** @param  string|array<string>|Closure|null  $resolveUsing  the related columns a cell is matched against, or a closure */
    public function relationship(string|Closure|null $name = null, string|array|Closure|null $resolveUsing = null): static
    {
        $this->relationship = $name ?? $this->name;
        $this->resolveRelationshipUsing = $resolveUsing;

        return $this;
    }

    public function validationAttribute(string|Closure|null $label): static
    {
        $this->validationAttribute = $label;

        return $this;
    }

    public function sensitive(bool|Closure $condition = true): static
    {
        $this->isSensitive = $condition;

        return $this;
    }

    /** @internal Called by the importer that owns the column. */
    public function importer(?Importer $importer): static
    {
        $this->importer = $importer;

        return $this;
    }

    /** The mapper's field for this column: a select over the file's headers. */
    public function getSelect(): Select
    {
        $select = Select::make("columnMap.{$this->name}")
            ->label($this->getLabel() ?? Str::headline($this->name))
            ->placeholder(trans('oriel::imports.modal.columns.placeholder'))
            ->required($this->isMappingRequired());

        $helperText = $this->evaluate($this->helperText, $this->bag());

        return is_string($helperText) ? $select->helperText($helperText) : $select;
    }

    /**
     * The headers this column is matched to without a mapper, and the one the mapper starts on: the
     * label, the name and each guess, lowercased, with spaces, dashes and underscores interchanged.
     *
     * @return list<string>
     */
    public function getGuesses(): array
    {
        $guesses = $this->evaluate($this->guesses, $this->bag());
        $guesses = [...(is_string($label = $this->getLabel()) && $label !== '' ? [$label] : []), $this->name, ...(is_array($guesses) ? array_values(array_filter($guesses, is_string(...))) : [])];

        $variants = [];

        foreach ($guesses as $guess) {
            $variants[] = Str::lower($guess);

            $spaced = str_replace(['-', '_'], ' ', Str::lower($guess));
            $variants[] = $spaced;

            if (str_contains($spaced, ' ')) {
                $variants[] = str_replace(' ', '-', $spaced);
                $variants[] = str_replace(' ', '_', $spaced);
            }
        }

        return array_values(array_unique($variants));
    }

    public function castState(mixed $state): mixed
    {
        $originalState = $state;
        $separator = $this->getArraySeparator();

        $state = $separator !== null && $separator !== ''
            ? array_values(array_filter(
                array_map($this->castStateItem(...), explode($separator, is_scalar($state) ? (string) $state : '')),
                static fn (mixed $item): bool => filled($item),
            ))
            : $this->castStateItem($state);

        if ($this->castStateUsing !== null) {
            return $this->evaluate($this->castStateUsing, [...$this->bag(), 'originalState' => $originalState, 'state' => $state]);
        }

        return $state;
    }

    public function fillRecord(mixed $state): void
    {
        if ($this->fillRecordUsing !== null) {
            $this->evaluate($this->fillRecordUsing, [...$this->bag(), 'state' => $state]);

            return;
        }

        $relationship = $this->getRelationship();

        if ($relationship instanceof BelongsTo) {
            $relationship->associate($this->resolveRelatedRecord($state));

            return;
        }

        if ($relationship !== null) {
            return;
        }

        $record = $this->getRecord();

        if ($record !== null) {
            data_set($record, $this->name, $state);
        }
    }

    public function saveRelationships(mixed $state): void
    {
        if ($this->saveRelationshipsUsing !== null) {
            $this->evaluate($this->saveRelationshipsUsing, [...$this->bag(), 'state' => $state]);

            return;
        }

        $relationship = $this->getRelationship();

        if (! $relationship instanceof BelongsToMany) {
            return;
        }

        $related = $this->resolveRelatedRecords(is_array($state) ? $state : [$state]);

        if ($related !== null) {
            $relationship->attach($related);
        }
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getExampleHeader(): string
    {
        $header = $this->evaluate($this->exampleHeader, $this->bag());

        return is_string($header) ? $header : $this->name;
    }

    /** @return array<mixed> */
    public function getDataValidationRules(): array
    {
        $rules = $this->resolvedRules($this->dataValidationRules);

        if ($this->hasRelationship()) {
            $rules[] = function (string $attribute, mixed $state, Closure $fail): void {
                if (blank($state)) {
                    return;
                }

                if ($this->isMultiple()) {
                    $state = is_array($state) ? $state : [$state];

                    if (($this->resolveRelatedRecords($state)?->count() ?? 0) >= count(array_filter($state, filled(...)))) {
                        return;
                    }

                    $fail('validation.exists')->translate();

                    return;
                }

                if ($this->resolveRelatedRecord($state) === null) {
                    $fail('validation.exists')->translate();
                }
            };
        }

        if (! $this->isMultiple() && ($enum = $this->getBackedEnum()) !== null) {
            $rules[] = 'nullable';
            $rules = [...$rules, ...self::enumRules($enum)];
        }

        return $rules;
    }

    /** @return array<mixed> */
    public function getNestedRecursiveDataValidationRules(): array
    {
        $rules = $this->resolvedRules($this->nestedRecursiveDataValidationRules);

        if ($this->isMultiple() && ($enum = $this->getBackedEnum()) !== null) {
            $rules = [...$rules, ...self::enumRules($enum)];
        }

        return $rules;
    }

    /**
     * A rule string splits as the validator splits one; anything else is refused rather than
     * dropping every rule.
     *
     * @param  array<mixed>|Closure  $rules
     * @return array<mixed>
     */
    private function resolvedRules(array|Closure $rules): array
    {
        $rules = $this->evaluate($rules, $this->bag());

        return match (true) {
            is_array($rules) => $rules,
            is_string($rules) => $rules === '' ? [] : explode('|', $rules),
            $rules === null => [],
            default => throw new InvalidArgumentException(sprintf('ImportColumn [%s]: rules() resolves to a list of rules or a rule string, not %s.', $this->name, get_debug_type($rules))),
        };
    }

    /**
     * Rule::enum() casts an int case's cell loosely, so `1.5` and `01` pass as 1 and land as
     * written, in v5 too. An int-backed enum therefore also wants the case's own digits.
     *
     * @param  class-string<BackedEnum>  $enum
     * @return list<mixed>
     */
    private static function enumRules(string $enum): array
    {
        $values = array_map(static fn (BackedEnum $case): int|string => $case->value, $enum::cases());

        if (! is_int($values[0] ?? null)) {
            return [Rule::enum($enum)];
        }

        return [
            static function (string $attribute, mixed $state, Closure $fail): void {
                if (is_string($state) && is_numeric($state) && (string) (int) $state !== $state) {
                    $fail('validation.enum')->translate();
                }
            },
            Rule::enum($enum),
        ];
    }

    public function resolveRelatedRecord(mixed $state): ?Model
    {
        if (! is_scalar($state)) {
            return null;
        }

        $key = (string) $state;

        if (array_key_exists($key, $this->resolvedRelatedRecords)) {
            $cached = $this->resolvedRelatedRecords[$key];

            return $cached instanceof Model ? $cached : null;
        }

        $relationship = $this->unconstrainedRelationship();

        if (! $relationship instanceof BelongsTo) {
            return null;
        }

        $query = $relationship->getQuery();

        if ($this->resolveRelationshipUsing === null) {
            return $this->resolvedRelatedRecords[$key] = $query->where($relationship->getQualifiedOwnerKeyName(), $state)->first();
        }

        $resolveUsing = $this->evaluate($this->resolveRelationshipUsing, [...$this->bag(), 'state' => $state]);

        if ($resolveUsing instanceof Model || blank($resolveUsing)) {
            return $this->resolvedRelatedRecords[$key] = $resolveUsing instanceof Model ? $resolveUsing : null;
        }

        return $this->resolvedRelatedRecords[$key] = self::whereAnyColumn($query, $resolveUsing, $state)?->first();
    }

    /**
     * @param  array<mixed>  $state
     * @return Collection<int, Model>|null
     */
    public function resolveRelatedRecords(array $state): ?Collection
    {
        $key = (string) json_encode($state);

        if (array_key_exists($key, $this->resolvedRelatedRecords)) {
            $cached = $this->resolvedRelatedRecords[$key];

            return $cached instanceof Collection ? $cached : null;
        }

        $relationship = $this->unconstrainedRelationship();

        if (! $relationship instanceof BelongsToMany) {
            return null;
        }

        $query = self::relatedQuery($relationship);

        if ($this->resolveRelationshipUsing === null) {
            return $this->resolvedRelatedRecords[$key] = $query->whereIn($relationship->getQualifiedRelatedKeyName(), $state)->get();
        }

        $resolveUsing = $this->evaluate($this->resolveRelationshipUsing, [...$this->bag(), 'state' => $state]);

        if ($resolveUsing instanceof Collection || blank($resolveUsing)) {
            /** @var Collection<int, Model>|null $resolved */
            $resolved = $resolveUsing instanceof Collection ? $resolveUsing : null;

            return $this->resolvedRelatedRecords[$key] = $resolved;
        }

        return $this->resolvedRelatedRecords[$key] = self::whereAnyColumn($query, $resolveUsing, $state, many: true)?->get();
    }

    public function isNumeric(): bool
    {
        return (bool) $this->evaluate($this->isNumeric, $this->bag());
    }

    public function isBoolean(): bool
    {
        return (bool) $this->evaluate($this->isBoolean, $this->bag());
    }

    public function isBlankStateIgnored(): bool
    {
        return (bool) $this->evaluate($this->isBlankStateIgnored, $this->bag());
    }

    public function getDecimalPlaces(): ?int
    {
        $places = $this->evaluate($this->decimalPlaces, $this->bag());

        return is_int($places) ? $places : null;
    }

    public function getArraySeparator(): ?string
    {
        $separator = $this->evaluate($this->arraySeparator, $this->bag());

        return is_string($separator) ? $separator : null;
    }

    /** Any separator but an empty one, a space included, where v5 ignores a blank one. */
    public function isMultiple(): bool
    {
        return ! in_array($this->getArraySeparator(), [null, ''], true);
    }

    public function getImporter(): ?Importer
    {
        return $this->importer;
    }

    public function getExample(): mixed
    {
        return Arr::first($this->getExamples());
    }

    /** @return array<mixed> */
    public function getExamples(): array
    {
        if ($this->examples !== null) {
            return Arr::wrap($this->evaluate($this->examples, $this->bag()));
        }

        // A closure may read the row, so its cases are not known up front.
        if ($this->enum instanceof Closure) {
            return [];
        }

        $enum = $this->getBackedEnum();

        return $enum === null ? [] : array_map(static fn (BackedEnum $case): int|string => $case->value, $enum::cases());
    }

    /** @return class-string<BackedEnum>|null */
    private function getBackedEnum(): ?string
    {
        $enum = $this->evaluate($this->enum, $this->bag());

        if (blank($enum)) {
            return null;
        }

        if (! is_string($enum) || ! is_a($enum, BackedEnum::class, allow_string: true)) {
            throw new InvalidArgumentException(sprintf('ImportColumn [%s]: enum() takes a backed enum, and [%s] is not one.', $this->name, is_string($enum) ? $enum : get_debug_type($enum)));
        }

        return $enum;
    }

    /** @return BelongsTo<Model, Model>|BelongsToMany<Model, Model>|null */
    public function getRelationship(): BelongsTo|BelongsToMany|null
    {
        $name = $this->getRelationshipName();
        $record = $this->getRecord();

        if ($name === null || $record === null) {
            return null;
        }

        $relationship = $record->{$name}();

        return $relationship instanceof BelongsTo || $relationship instanceof BelongsToMany ? $relationship : null;
    }

    public function getRelationshipName(): ?string
    {
        $name = $this->evaluate($this->relationship, $this->bag());

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function hasRelationship(): bool
    {
        return $this->getRelationshipName() !== null;
    }

    public function getRecord(): ?Model
    {
        return $this->importer?->getRecord();
    }

    public function isMappingRequired(): bool
    {
        return (bool) $this->evaluate($this->isMappingRequired, $this->bag());
    }

    public function isMappingRequiredForNewRecordsOnly(): bool
    {
        return (bool) $this->evaluate($this->isMappingRequiredForNewRecordsOnly, $this->bag());
    }

    public function getValidationAttribute(): ?string
    {
        $attribute = $this->evaluate($this->validationAttribute, $this->bag());

        if (is_string($attribute)) {
            return $attribute;
        }

        $label = $this->getLabel();

        return $label !== null && $label !== '' ? Str::lcfirst($label) : null;
    }

    public function getLabel(): ?string
    {
        $label = $this->evaluate($this->label, $this->bag());

        return is_string($label) ? $label : null;
    }

    public function isSensitive(): bool
    {
        return (bool) $this->evaluate($this->isSensitive, $this->bag());
    }

    private function castStateItem(mixed $state): mixed
    {
        if (is_string($state)) {
            $state = trim($state);
        }

        if (blank($state)) {
            return null;
        }

        if ($this->isBoolean()) {
            return match (strtolower(is_scalar($state) ? (string) $state : '')) {
                '1', 'true', 'yes', 'y', 'on' => true,
                '0', 'false', 'no', 'n', 'off' => false,
                default => (bool) $state,
            };
        }

        return $this->isNumeric() ? $this->castNumericStateItem($state) : $state;
    }

    /**
     * A numeric cell is cast as a numeric form field's state is, so `1e2` is 100. A cell that is
     * not a number keeps v5's clean-up of currency symbols and thousands separators when that
     * leaves a number, and otherwise stays as written for the rules to refuse.
     */
    private function castNumericStateItem(mixed $state): mixed
    {
        if (! is_numeric($state)) {
            $stripped = preg_replace('/[^0-9.-]/', '', is_scalar($state) ? (string) $state : '');

            if (! is_numeric($stripped)) {
                return $state;
            }

            $state = $stripped;
        }

        $number = NumberCast::cast($state, integer: false);
        $places = $this->getDecimalPlaces();

        return $places === null || ! is_float($number) ? $number : round($number, $places);
    }

    /**
     * The relation without its parent constraint, to find records by any column.
     *
     * @return BelongsTo<Model, Model>|BelongsToMany<Model, Model>|null
     */
    private function unconstrainedRelationship(): BelongsTo|BelongsToMany|null
    {
        $relationship = Relation::noConstraints(fn (): BelongsTo|BelongsToMany|null => $this->getRelationship());

        return $relationship instanceof BelongsTo || $relationship instanceof BelongsToMany ? $relationship : null;
    }

    /**
     * The related records a cell may name. A BelongsToMany's pivot join would find only records
     * already attached, so it becomes a left join carrying the pivot's own conditions, as v5's
     * relationship joiner makes it.
     *
     * @param  BelongsToMany<Model, Model>  $relationship
     * @return Builder<Model>
     */
    private static function relatedQuery(BelongsToMany $relationship): Builder
    {
        $query = $relationship->getQuery();
        $base = $query->getQuery();
        $join = $base->joins[0] ?? null;

        if ($join instanceof JoinClause) {
            $join->type = 'left';
            $pivotWheres = array_filter($base->wheres, static fn (array $where): bool => is_string($where['column'] ?? null) && str_starts_with($where['column'], $relationship->getTable().'.'));
            $join->wheres = [...$join->wheres, ...$pivotWheres];
            $base->wheres = array_diff_key($base->wheres, $pivotWheres);
        }

        return $query->distinct()->select($query->getModel()->getTable().'.*');
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>|null
     */
    private static function whereAnyColumn(Builder $query, mixed $columns, mixed $state, bool $many = false): ?Builder
    {
        if (! is_string($columns) && ! is_array($columns)) {
            return null;
        }

        $query->where(static function (Builder $query) use ($columns, $state, $many): void {
            foreach (Arr::wrap($columns) as $column) {
                if (is_string($column)) {
                    $many ? $query->orWhereIn($column, Arr::wrap($state)) : $query->orWhere($column, $state);
                }
            }
        });

        return $query;
    }

    /** @return array<string, mixed> */
    private function bag(): array
    {
        return [
            'column' => $this,
            'importer' => $this->importer,
            'record' => $this->importer?->getRecord(),
            'data' => $this->importer?->getData() ?? [],
            'originalData' => $this->importer?->getOriginalData() ?? [],
            'options' => $this->importer?->getOptions() ?? [],
        ];
    }
}
