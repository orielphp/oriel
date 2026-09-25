<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One comparison a constraint offers: its wire name, two labels, the settings it reads, and the
 * query it compiles to.
 *
 * A divergence from v5, which makes every operator a class (`ContainsOperator`, `IsMinOperator`,
 * and so on) because `HasOperators::operators()` accepts instances and class-strings. Here an
 * author restricts operators by name through `Constraint::operators([...])`, which serializes
 * as-is and reads the same in PHP and the URL. The one v5 operator an author names directly,
 * `IsRelatedToOperator` inside `selectable()`, is `RelationshipConstraint::selectable(string
 * $titleAttribute)` here.
 *
 * The apply closure receives the qualified column, never a name from the rule: the column comes
 * from the authored `Constraint::attribute()`.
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
     * Every settings key this operator accepts, the boundary's whitelist: a rule carrying any
     * other key is refused, not trimmed.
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
     * The `$target` is whatever the owning constraint points its operators at. A scalar family
     * passes the qualified column; the relationship family passes the relationship path,
     * unqualified because it names a relation. Either way it comes from the authored constraint
     * and never from the tree.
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
