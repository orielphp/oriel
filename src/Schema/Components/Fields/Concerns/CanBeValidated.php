<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Fields\BooleanField;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Utilities\Get;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;

/**
 * The rules a field declares, under v5's names. A rules source, not an authority: the
 * application's FormRequest composes them through Form::getValidationRules() and wins on any
 * key. Order follows v5: required or nullable, length rules, the option `in` rule, the value's
 * format, then the author's rules. A closure is a resolver evaluated with the ordinary bag
 * ($get, $operation, $record).
 */
trait CanBeValidated
{
    /** @var list<array{0: mixed, 1: bool|Closure}> */
    private array $validationRules = [];

    /** @var array<string, string|Closure> */
    private array $validationMessages = [];

    /** @var list<array{0: mixed, 1: bool|Closure}> */
    private array $nestedRecursiveValidationRules = [];

    private string|Closure|null $validationAttribute = null;

    private bool|Closure|null $dehydrated = null;

    private bool|Closure $shouldUniqueValidationIgnoreRecordByDefault = true;

    /**
     * The asterisk, and the source of the `required` rule under composition. A closure resolves
     * through the ordinary bag.
     */
    public function required(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('required', $condition, false);
    }

    public function isRequired(): bool
    {
        return $this->evaluate($this->propValue('required'), $this->evaluationBag()) === true;
    }

    public function rule(mixed $rule, bool|Closure $condition = true): static
    {
        $this->validationRules[] = [$rule, $condition];

        return $this;
    }

    /**
     * A pipe-delimited string is exploded; a closure is appended whole and resolved later.
     *
     * @param  string|array<int, mixed>|Closure  $rules
     */
    public function rules(string|array|Closure $rules, bool|Closure $condition = true): static
    {
        if ($rules instanceof Closure) {
            return $this->rule($rules, $condition);
        }

        foreach (is_string($rules) ? explode('|', $rules) : $rules as $rule) {
            if (is_string($rule) && trim($rule) === '') {
                throw new InvalidArgumentException('A validation rule cannot be an empty string.');
            }

            $this->rule($rule, $condition);
        }

        return $this;
    }

    /**
     * One rule per value of an array field, under `{name}.*` (`distinct` on tags, `email` per
     * address).
     */
    public function nestedRecursiveRule(mixed $rule, bool|Closure $condition = true): static
    {
        if ($this instanceof OwnsSubtreeState) {
            throw new InvalidArgumentException('A repeater or builder compiles its rows from its item schema, so a rule for each item belongs on the fields inside the item, not on the owner. nestedRecursiveRule() is for a field whose value is a plain list, such as a tags input or a multiple select.');
        }

        $this->nestedRecursiveValidationRules[] = [$rule, $condition];

        return $this;
    }

    /**
     * @param  string|array<int, mixed>  $rules
     */
    public function nestedRecursiveRules(string|array $rules, bool|Closure $condition = true): static
    {
        foreach (is_string($rules) ? explode('|', $rules) : $rules as $rule) {
            if (is_string($rule) && trim($rule) === '') {
                throw new InvalidArgumentException('A validation rule cannot be an empty string.');
            }

            $this->nestedRecursiveRule($rule, $condition);
        }

        return $this;
    }

    /**
     * Refuses a value a sibling item of the enclosing repeater or builder holds, as v5's closure
     * rule does: a list fails on any overlap, a boolean allows one true sibling (and requires one
     * when required()), anything else fails on an equal sibling. Blank state, and a field outside
     * an item, pass. Laravel's `distinct` string cannot do this on an item field: each row's rules
     * compile against that row alone (ADR-0158).
     */
    public function distinct(bool|Closure $condition = true): static
    {
        return $this->rule(static fn (Field $component, Get $get): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component, $get): void {
            $siblings = $component->siblingItemStates($get);

            if (blank($value) || $siblings === null || $siblings === []) {
                return;
            }

            $message = $component->getValidationMessages()['distinct'] ?? null;

            if ($component instanceof BooleanField) {
                $isTrue = static fn (mixed $state): bool => filter_var($state, FILTER_VALIDATE_BOOL);
                $siblingIsTrue = array_any($siblings, $isTrue);

                if ($isTrue($value) && $siblingIsTrue) {
                    $fail($component->getValidationMessages()['distinct.only_one_must_be_selected'] ?? 'oriel::validation.distinct.only_one_must_be_selected')->translate();
                } elseif (! $isTrue($value) && ! $siblingIsTrue && $component->isRequired()) {
                    $fail($component->getValidationMessages()['distinct.must_be_selected'] ?? 'oriel::validation.distinct.must_be_selected')->translate();
                }

                return;
            }

            $held = self::itemValues($siblings);

            if (array_any(self::itemValues([$value]), static fn (mixed $one): bool => in_array($one, $held))) {
                $fail($message ?? 'validation.distinct')->translate();
            }
        }, $condition);
    }

    /**
     * v5's `unique()`: Laravel's `Rule::unique()` on `$table` (a table or a model class, the form's
     * model by default) and `$column` (the field's name by default), ignoring the form's record
     * unless `$ignoreRecord` is false, or `$ignorable` when given. `$modifyRuleUsing` receives
     * `$rule` and may return a replacement. With no table and no model the rule is left out, as in
     * v5 (ADR-0073 amendment 2026-11-29).
     */
    public function unique(string|Closure|null $table = null, string|Closure|null $column = null, Model|Closure|null $ignorable = null, ?bool $ignoreRecord = null, ?Closure $modifyRuleUsing = null): static
    {
        return $this->rule(static function (Field $component, ?string $model, ?Model $record) use ($table, $column, $ignorable, $ignoreRecord, $modifyRuleUsing): mixed {
            $table = self::ruleTable($component->evaluate($table) ?? $model);

            if ($table === null) {
                return null;
            }

            $ignoreRecord ??= $component->shouldUniqueValidationIgnoreRecordByDefault();
            $ignorable = $ignoreRecord && $ignorable === null ? $record : $component->evaluate($ignorable);
            $rule = Rule::unique($table, self::ruleColumn($component, $column));

            if ($ignorable instanceof Model) {
                $rule->ignore($ignorable->getOriginal($ignorable->getKeyName()), $ignorable->getQualifiedKeyName());
            }

            return $modifyRuleUsing === null ? $rule : ($component->evaluate($modifyRuleUsing, ['rule' => $rule]) ?? $rule);
        });
    }

    /**
     * v5's `scopedUnique()`: the value must not be held by another row of `$model` (the form's
     * model by default) in `$column` (the field's name by default), asked through the model's own
     * query so its global scopes apply. The form's record is ignored unless `$ignoreRecord` is
     * false, or `$ignorable` when given. `$modifyQueryUsing` receives `$query` and may return a
     * replacement. With no model the rule is left out, as in v5.
     */
    public function scopedUnique(string|Closure|null $model = null, string|Closure|null $column = null, Model|Closure|null $ignorable = null, ?bool $ignoreRecord = null, ?Closure $modifyQueryUsing = null): static
    {
        $declared = $model;

        return $this->rule(static function (Field $component, ?string $model, ?Model $record) use ($declared, $column, $ignorable, $ignoreRecord, $modifyQueryUsing): ?Closure {
            $class = $component->evaluate($declared) ?? $model;

            if (! is_string($class) || ! is_a($class, Model::class, true)) {
                return null;
            }

            $column = self::ruleColumn($component, $column);
            $ignoreRecord ??= $component->shouldUniqueValidationIgnoreRecordByDefault();
            $ignorable = $ignoreRecord && $ignorable === null ? $record : $component->evaluate($ignorable);

            return static function (string $attribute, mixed $value, Closure $fail) use ($component, $class, $column, $ignorable, $modifyQueryUsing): void {
                $query = $class::query()->where($column, $value);

                if ($ignorable instanceof Model) {
                    $query->whereKeyNot($ignorable->getKey());
                }

                $query = $modifyQueryUsing === null ? $query : ($component->evaluate($modifyQueryUsing, ['query' => $query]) ?? $query);

                if ($query instanceof Builder && $query->exists()) {
                    $fail($component->getValidationMessages()['unique'] ?? 'validation.unique')->translate();
                }
            };
        });
    }

    /**
     * v5's `scopedExists()`: the value must be held by a row of `$model` (the form's model by
     * default) in `$column` (the field's name by default), asked through the model's own query so
     * its global scopes apply, soft deleted rows included as v5 counts them. `$modifyQueryUsing`
     * receives `$query` and may return a replacement. With no model the rule is left out, as in v5.
     */
    public function scopedExists(string|Closure|null $model = null, string|Closure|null $column = null, ?Closure $modifyQueryUsing = null): static
    {
        $declared = $model;

        return $this->rule(static function (Field $component, ?string $model) use ($declared, $column, $modifyQueryUsing): ?Closure {
            $class = $component->evaluate($declared) ?? $model;

            if (! is_string($class) || ! is_a($class, Model::class, true)) {
                return null;
            }

            $column = self::ruleColumn($component, $column);

            return static function (string $attribute, mixed $value, Closure $fail) use ($component, $class, $column, $modifyQueryUsing): void {
                $query = $class::query()->where($column, $value)->withoutGlobalScope(SoftDeletingScope::class);
                $query = $modifyQueryUsing === null ? $query : ($component->evaluate($modifyQueryUsing, ['query' => $query]) ?? $query);

                if ($query instanceof Builder && ! $query->exists()) {
                    $fail($component->getValidationMessages()['exists'] ?? 'validation.exists')->translate();
                }
            };
        });
    }

    /**
     * v5's `exists()`: Laravel's `Rule::exists()` on `$table` (a table or a model class, the form's
     * model by default) and `$column` (the field's name by default). `$modifyRuleUsing` receives
     * `$rule` and may return a replacement. With no table and no model the rule is left out, as in
     * v5.
     */
    public function exists(string|Closure|null $table = null, string|Closure|null $column = null, ?Closure $modifyRuleUsing = null): static
    {
        return $this->rule(static function (Field $component, ?string $model) use ($table, $column, $modifyRuleUsing): mixed {
            $table = self::ruleTable($component->evaluate($table) ?? $model);

            if ($table === null) {
                return null;
            }

            $rule = Rule::exists($table, self::ruleColumn($component, $column));

            return $modifyRuleUsing === null ? $rule : ($component->evaluate($modifyRuleUsing, ['rule' => $rule]) ?? $rule);
        });
    }

    /** A table name, or a model class resolved to its connection and table, as Laravel resolves only a namespaced one. */
    private static function ruleTable(mixed $table): ?string
    {
        if (! is_string($table) || $table === '') {
            return null;
        }

        if (! is_a($table, Model::class, true)) {
            return $table;
        }

        $instance = new $table;

        return ($instance->getConnectionName() === null ? '' : $instance->getConnectionName().'.').$instance->getTable();
    }

    /** The column a database rule reads: declared, else the field's own name (an item field's last segment, v5's getName()). */
    private static function ruleColumn(Field $component, string|Closure|null $column): string
    {
        $column = $component->evaluate($column) ?? Str::afterLast($component->stateName() ?? '', '.');

        return is_string($column) && $column !== '' ? $column : 'NULL';
    }

    public function uniqueValidationIgnoresRecordByDefault(bool|Closure $condition = true): static
    {
        $this->shouldUniqueValidationIgnoreRecordByDefault = $condition;

        return $this;
    }

    public function shouldUniqueValidationIgnoreRecordByDefault(): bool
    {
        return $this->evaluate($this->shouldUniqueValidationIgnoreRecordByDefault, $this->evaluationBag()) === true;
    }

    /**
     * Each sibling item's value at this field's place in the item, keyed by its absolute path,
     * from the state the pass evaluates against; null outside a repeater or builder item. The
     * template's key is `*`, so every item is its sibling.
     *
     * @return array<string, mixed>|null
     */
    protected function siblingItemStates(Get $get): ?array
    {
        if (! preg_match('/^(.+)\.(\d+|\*)((?:\..+)?)$/', $this->fieldName() ?? '', $match)) {
            return null;
        }

        [, $owner, $key, $tail] = $match;
        $rows = $get($owner, isAbsolute: true);
        $siblings = [];

        foreach (is_array($rows) ? array_keys($rows) : [] as $item) {
            if ((string) $item !== $key) {
                $siblings[$owner.'.'.$item.$tail] = $get($owner.'.'.$item.$tail, isAbsolute: true);
            }
        }

        return $siblings;
    }

    /**
     * Item states flattened to the filled values they hold, a backed enum as its value.
     *
     * @param  array<array-key, mixed>  $states
     * @return list<mixed>
     */
    protected static function itemValues(array $states): array
    {
        $values = array_merge([], ...array_map(static fn (mixed $state): array => is_array($state) ? array_values($state) : [$state], array_values($states)));

        return array_values(array_filter(
            array_map(static fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $values),
            filled(...),
        ));
    }

    /**
     * Defaults to the label with its first letter lowercased, as in v5, so a message reads as a
     * sentence.
     */
    public function validationAttribute(string|Closure|null $label): static
    {
        $this->validationAttribute = $label;

        return $this;
    }

    /**
     * Keyed by rule name; replaces the whole map, as in v5.
     *
     * @param  array<string, string|Closure>  $messages
     */
    public function validationMessages(array $messages): static
    {
        foreach (array_keys($messages) as $rule) {
            if (trim($rule) === '') {
                throw new InvalidArgumentException('Validation messages are keyed by rule name, such as "required" or "max".');
            }
        }

        $this->validationMessages = $messages;

        return $this;
    }

    /**
     * Whether the field writes. Unset, it follows disabled(), as v5's disabled() makes saved()
     * false; dehydrated() opts a disabled field back in, its posted value validated and trusted. A
     * field that does not write derives `exclude` (dropped from validated data, its own rules
     * skipped) and leaves a non-navigating save's writable set; a sibling rule such as `confirmed`
     * still reads it. Unlike v5, which keeps validating, a non-writing field's own rules are
     * skipped: Laravel has no rule for "validate, then drop".
     */
    public function dehydrated(bool|Closure $condition = true): static
    {
        $this->dehydrated = $condition;

        return $this;
    }

    /**
     * Kept out of a save on this operation by disabled(), dehydrated(false) or hidden(), each
     * decided as isHiddenAt() decides it: a closure needing more than the operation is not read,
     * since the boundary has no row to evaluate it against.
     */
    protected function isUnsavedAt(string $operation): bool
    {
        if ($this->isHiddenAt($operation) || $this->isUnsavedByContainerAt($operation)) {
            return true;
        }

        return $this->dehydrated !== null
            ? self::conditionAt($this->dehydrated, $operation) === false
            : self::conditionAt($this->propValue('disabled'), $operation) === true;
    }

    protected function dehydrationDeclaration(): bool|Closure|null
    {
        return $this->dehydrated;
    }

    public function isDehydrated(): bool
    {
        if ($this->isUnsavedByContainer()) {
            return false;
        }

        $dehydrated = $this->evaluate($this->dehydrated, $this->evaluationBag());

        return $dehydrated === null ? ! $this->isDisabled() : $dehydrated === true;
    }

    /** Whether a posted numeric string is validated as the number it spells, as in v5. */
    public function castsStateToNumber(): bool
    {
        return false;
    }

    /** Whether that number is an integer rather than a float, as in v5. */
    public function castsStateToInteger(): bool
    {
        return false;
    }

    /**
     * Visibility and dehydration are decided by the Form's walk, because a hidden container hides
     * everything beneath it.
     *
     * @return list<mixed>
     */
    public function getValidationRules(): array
    {
        $rules = [$this->isRequired() ? 'required' : 'nullable'];

        foreach ([...$this->derivedShapeRules(), ...$this->derivedLengthRules()] as $rule) {
            $rules[] = $rule;
        }

        $values = $this->optionValuesForValidation();

        if ($values !== null && ! $this->validatesOptionsPerItem()) {
            $rules[] = Rule::in($values);
        }

        return [...$rules, ...$this->derivedFormatRules(), ...$this->resolveDeclaredRules($this->validationRules)];
    }

    /**
     * Under `{name}.*`: a multi-valued choice field's option whitelist, then the author's nested
     * rules.
     *
     * @return list<mixed>
     */
    public function getNestedRecursiveValidationRules(): array
    {
        $rules = [];
        $values = $this->optionValuesForValidation();

        if ($values !== null && $this->validatesOptionsPerItem()) {
            $rules[] = Rule::in($values);
        }

        return [...$rules, ...$this->resolveDeclaredRules($this->nestedRecursiveValidationRules)];
    }

    /**
     * @param  list<array{0: mixed, 1: bool|Closure}>  $declared
     * @return list<mixed>
     */
    private function resolveDeclaredRules(array $declared): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        foreach ($declared as [$rule, $condition]) {
            if ($this->evaluate($condition, $bag) !== true) {
                continue;
            }

            $resolved = $this->evaluate($rule, $bag);

            if (is_array($resolved)) {
                foreach ($resolved as $member) {
                    $rules[] = $member;
                }

                continue;
            }

            if ($resolved !== null) {
                $rules[] = $resolved;
            }
        }

        return $rules;
    }

    /**
     * For v5's implicit `in` rule; null for a field without a closed option list.
     *
     * @return list<mixed>|null
     */
    protected function optionValuesForValidation(): ?array
    {
        return null;
    }

    /** Whether the option whitelist applies per value (`{name}.*`) rather than to the key. */
    protected function validatesOptionsPerItem(): bool
    {
        return false;
    }

    /**
     * A field validated per value holds a list, so it derives `array`: otherwise a forged scalar
     * would pass `nullable`, match no `{name}.*` rule and reach validated() untouched.
     *
     * @return list<mixed>
     */
    protected function derivedShapeRules(): array
    {
        return $this->validatesOptionsPerItem() || $this->nestedRecursiveValidationRules !== [] ? ['array'] : [];
    }

    /**
     * The shape of the value the field's control writes (a date format, an E.164 number, a signed
     * upload token), so a composing request refuses what the field cannot produce.
     *
     * @return list<mixed>
     */
    protected function derivedFormatRules(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function getValidationMessages(): array
    {
        $bag = $this->evaluationBag();
        $messages = [];

        foreach ($this->validationMessages as $rule => $message) {
            $resolved = $this->evaluate($message, $bag);

            if (is_string($resolved) && $resolved !== '') {
                $messages[$rule] = $resolved;
            }
        }

        return $messages;
    }

    public function getValidationAttribute(): ?string
    {
        $bag = $this->evaluationBag();
        $explicit = $this->evaluate($this->validationAttribute, $bag);

        if (is_string($explicit) && $explicit !== '') {
            return $explicit;
        }

        $label = $this->getLabel();

        return $label !== null ? Str::lcfirst($label) : null;
    }

    /**
     * maxLength()/minLength() also derive `max:`/`min:` under composition, as in v5.
     *
     * @return list<string>
     */
    private function derivedLengthRules(): array
    {
        $bag = $this->evaluationBag();
        $rules = [];

        foreach (['minLength' => 'min', 'maxLength' => 'max'] as $prop => $rule) {
            $length = $this->evaluate($this->propValue($prop), $bag);

            if (is_int($length)) {
                $rules[] = $rule.':'.$length;
            }
        }

        return $rules;
    }
}
