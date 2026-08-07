<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One VALIDATED `or` node (ADR-0054 D1): two or more groups, each an AND-list
 * of its own, joined by OR.
 *
 * A group IS a tree, which is the whole recursion: `RuleTree` holds a list of
 * Rule and OrGroup, and an OrGroup holds a list of RuleTree. Nothing else in
 * the shape is recursive, and depth is measured by how many OrGroups deep a
 * node sits.
 *
 * Filament v5 spells this with three levels instead of two, because its
 * RuleBuilder rides its Builder field: an `or` BLOCK whose data holds a
 * `groups` REPEATER whose each item holds a nested `rules` RULE BUILDER
 * (`Forms/Components/RuleBuilder.php:50-72`, v5.7.6). Oriel's rule tree is its
 * own node type rather than a Builder, so the repeater level has nothing to
 * carry and is dropped.
 */
final readonly class OrGroup
{
    /**
     * @param  list<RuleTree>  $groups
     */
    public function __construct(public array $groups) {}

    /**
     * Wraps the whole disjunction in one nested WHERE so its precedence cannot
     * leak into the surrounding AND-list, then joins the groups with orWhere,
     * each group nested again so ITS conjunction is grouped too. Both levels of
     * parentheses are load bearing: without the outer one an OR beside two ANDs
     * changes the meaning of the whole tree, and without the inner one a group
     * of two rules loses its own binding.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function apply(Builder $query): Builder
    {
        return $query->where(function (Builder $outer): void {
            $first = true;

            foreach ($this->groups as $group) {
                $outer->{$first ? 'where' : 'orWhere'}(static function (Builder $inner) use ($group): void {
                    $group->applyTo($inner);
                });

                $first = false;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        return [
            'type' => RuleTree::OR_TYPE,
            'groups' => array_map(
                static fn (RuleTree $group): array => ['rules' => $group->toWire()],
                $this->groups,
            ),
        ];
    }

    public function summary(): string
    {
        $parts = [];

        foreach ($this->groups as $group) {
            $summary = $group->summary();

            if ($summary !== '') {
                $parts[] = str_contains($summary, ' '.self::andWord().' ') ? "({$summary})" : $summary;
            }
        }

        return implode(' '.self::orWord().' ', $parts);
    }

    public function ruleCount(): int
    {
        $count = 0;

        foreach ($this->groups as $group) {
            $count += $group->ruleCount();
        }

        return $count;
    }

    private static function andWord(): string
    {
        return (string) trans('oriel::query-builder.and');
    }

    private static function orWord(): string
    {
        return (string) trans('oriel::query-builder.or');
    }
}
