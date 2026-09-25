<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Closure;
use Oriel\Oriel\Schema\Component;

/**
 * One field of an operator's settings: its wire name, the value contract the boundary enforces,
 * and the control the client renders. Declared together on purpose: v5 declares the control in
 * `getFormSchema()` and re-reads the value through a separate `get*Setting()` helper, so the two
 * can drift. Here the boundary derives the accepted keys from this list, so an operator cannot
 * ship a control the validator does not know, nor validate a key the client is never offered.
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
     * The serialized control. The field name stays relative (`text`, not `rules.0.settings.text`)
     * because a rule's position is the client's to know: the tree is filter state the renderer
     * owns until Apply, and an absolute path would make the control unusable at a second position.
     *
     * @return array<string, mixed>
     */
    public function toNode(Constraint $constraint): array
    {
        return $this->component($constraint)->toNode();
    }
}
