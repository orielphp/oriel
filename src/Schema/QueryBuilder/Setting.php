<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Oriel\Oriel\Schema\Component;

/**
 * One field of an operator's settings (ADR-0054 D2): its wire name, the value
 * contract the boundary enforces, and the control the client renders.
 *
 * The two halves are declared TOGETHER on purpose. Filament v5 splits them:
 * `Operator::getFormSchema()` declares the control and the operator's own
 * `apply()` re-reads the value through a separate `get*Setting()` helper, so a
 * control and its validator can drift apart silently. Here the boundary derives
 * the accepted keys from this list, which means an operator cannot ship a
 * control the validator does not know about, nor validate a key the client is
 * never offered.
 */
final readonly class Setting
{
    /**
     * @param  Closure(Constraint): Component  $node  The client's control, built
     *                                                against the owning constraint so a
     *                                                Select can read its options.
     */
    public function __construct(
        public string $name,
        public SettingKind $kind,
        private Closure $node,
    ) {}

    /**
     * @param  Closure(Constraint): Component  $node
     */
    public static function make(string $name, SettingKind $kind, Closure $node): self
    {
        return new self($name, $kind, $node);
    }

    public function component(Constraint $constraint): Component
    {
        return ($this->node)($constraint);
    }

    /**
     * The serialized control. The field name stays RELATIVE (`text`, not
     * `rules.0.settings.text`) because a rule's position is the client's to
     * know: the tree is filter state the renderer owns until Apply, so binding
     * an absolute path here would make the same operator's control unusable at
     * a second position (ADR-0054 D4a).
     *
     * @return array<string, mixed>
     */
    public function toNode(Constraint $constraint): array
    {
        return $this->component($constraint)->toNode();
    }
}
