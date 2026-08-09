<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One comparison a constraint offers (ADR-0054 D3): its wire name, its two
 * labels, the settings it reads, and the query it compiles to.
 *
 * DIVERGENCE from Filament v5, recorded rather than accidental. v5 makes every
 * operator a class (`ContainsOperator`, `IsMinOperator`, sixteen of them in the
 * scalar families alone) because `HasOperators::operators()` accepts instances
 * and class-strings, so an author restricting a constraint's operator list
 * names the classes. In Oriel's slice-1 surface no author ever names an
 * operator class: restriction is by NAME through `Constraint::operators([...])`,
 * which serializes as-is and reads the same in PHP and in the URL. The one v5
 * operator an author DOES name, `IsRelatedToOperator::make()` inside
 * `RelationshipConstraint::selectable()`, belongs to the filed relationship
 * slice, and its authoring shape is that slice's decision to take.
 *
 * The apply closure receives the QUALIFIED column, never a name from the rule:
 * the column comes from the authored `Constraint::attribute()` and the tree has
 * no say in it (ADR-0054 D2, extending the ADR-0011 D3 boundary).
 */
final readonly class Operator
{
    /**
     * @param  list<Setting>  $settings
     * @param  Closure(Builder<covariant Model>, string, array<string, mixed>, bool): Builder<covariant Model>  $apply
     */
    private function __construct(
        public string $name,
        public string $labelKey,
        public string $inverseLabelKey,
        public array $settings,
        private Closure $apply,
    ) {}

    /**
     * @param  list<Setting>  $settings
     * @param  Closure(Builder<covariant Model>, string, array<string, mixed>, bool): Builder<covariant Model>  $apply
     */
    public static function make(
        string $name,
        string $labelKey,
        string $inverseLabelKey,
        array $settings,
        Closure $apply,
    ): self {
        return new self($name, $labelKey, $inverseLabelKey, $settings, $apply);
    }

    /**
     * Every settings key this operator accepts. The boundary's whitelist: a
     * rule carrying any other key is refused, not trimmed.
     *
     * @return list<string>
     */
    public function settingNames(): array
    {
        return array_map(static fn (Setting $setting): string => $setting->name, $this->settings);
    }

    public function setting(string $name): ?Setting
    {
        foreach ($this->settings as $setting) {
            if ($setting->name === $name) {
                return $setting;
            }
        }

        return null;
    }

    /**
     * The `$target` is whatever the owning constraint points its operators at,
     * and the constraint is the only thing that decides it. A scalar family
     * passes the QUALIFIED COLUMN; the relationship family passes the
     * RELATIONSHIP PATH, which must not be qualified because it names a
     * relation rather than a column. Either way it comes from the authored
     * constraint and never from the tree (ADR-0054 D2).
     *
     * @param  Builder<covariant Model>  $query
     * @param  array<string, mixed>  $settings
     * @return Builder<covariant Model>
     */
    public function apply(Builder $query, string $target, array $settings, bool $inverse): Builder
    {
        return ($this->apply)($query, $target, $settings, $inverse);
    }

    /**
     * The operator's wire object, inside its constraint's entry.
     *
     * @return array<string, mixed>
     */
    public function toArray(Constraint $constraint): array
    {
        $wire = [
            'name' => $this->name,
            'label' => $constraint->operatorLabel($this->labelKey),
            'inverseLabel' => $constraint->operatorLabel($this->inverseLabelKey),
        ];

        if ($this->settings !== []) {
            $wire['settings'] = array_map(
                fn (Setting $setting): array => $setting->toNode($constraint),
                $this->settings,
            );
        }

        return $wire;
    }
}
