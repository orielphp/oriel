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
}
