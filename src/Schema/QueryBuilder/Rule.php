<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One VALIDATED leaf of a rule tree (ADR-0054 D2).
 *
 * Existing is the guarantee. A Rule can only be constructed by RuleTree's
 * parser, which has already checked that the constraint is authored, that the
 * operator is one the constraint offers, and that every setting is a key that
 * operator declares carrying a value its kind accepts. Nothing downstream
 * re-checks, because nothing downstream can be reached without passing through
 * that parser first: the settings here are coerced PHP values, not request
 * strings.
 */
final readonly class Rule
{
    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public Constraint $constraint,
        public Operator $operator,
        public array $settings,
        public bool $inverse,
    ) {}

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function apply(Builder $query): Builder
    {
        return $this->constraint->applyOperator($query, $this->operator, $this->settings, $this->inverse);
    }

    /**
     * The rule's own wire form, the shape it must be resubmitted in.
     *
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $wire = [
            'type' => $this->constraint->name(),
            'operator' => $this->inverse ? "{$this->operator->name}.inverse" : $this->operator->name,
        ];

        if ($this->settings !== []) {
            $wire['settings'] = $this->settings;
        }

        return $wire;
    }

    /**
     * The human summary this rule contributes to the filter's chip text, in
     * v5's own shape: the attribute label, then the operator's label in the
     * direction it was applied.
     */
    public function summary(): string
    {
        $operatorLabel = $this->inverse
            ? $this->constraint->operatorLabel($this->operator->inverseLabelKey)
            : $this->constraint->operatorLabel($this->operator->labelKey);

        $values = [];

        foreach ($this->settings as $value) {
            $values[] = implode(', ', array_map(self::stringify(...), is_array($value) ? $value : [$value]));
        }

        return trim(sprintf(
            '%s %s %s',
            $this->constraint->resolvedLabel(),
            mb_strtolower($operatorLabel),
            implode(' ', $values),
        ));
    }

    /**
     * A setting value in chip text. Every kind the boundary produces is a
     * string, an int, a float or a list of those, so anything else would be a
     * value that never came through parseSettings().
     */
    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            default => '',
        };
    }
}
