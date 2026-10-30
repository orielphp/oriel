<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One validated `or` node: two or more groups, each an AND-list of its own, joined by OR.
 *
 * A group is a tree, which is the whole recursion: `RuleTree` holds a list of Rule and OrGroup,
 * and an OrGroup holds a list of RuleTree. Depth is how many OrGroups deep a node sits.
 *
 * v5 spells this with three levels because its RuleBuilder rides its Builder field: an `or`
 * block holding a `groups` repeater whose items each hold a nested `rules` rule builder.
 * Oriel's rule tree is its own node type, so the repeater level has nothing to carry and is
 * dropped.
 */
final readonly class OrGroup
{
    /**
     * @param  list<RuleTree>  $groups
     */
    public function __construct(public array $groups) {}

    /**
     * Wraps the whole disjunction in one nested WHERE so its precedence cannot leak into the
     * surrounding AND-list, then joins the groups with orWhere, each nested again so its
     * conjunction is grouped. Both levels are load-bearing: without the outer, an OR beside two
     * ANDs changes the tree's meaning; without the inner, a two-rule group loses its binding.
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

    public function ruleCount(): int
    {
        $count = 0;

        foreach ($this->groups as $group) {
            $count += $group->ruleCount();
        }

        return $count;
    }
}
