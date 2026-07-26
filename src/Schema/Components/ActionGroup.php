<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * A group node (ADR-0015): it collects actions behind one dropdown trigger and
 * may appear anywhere an action can, including inside a table's recordActions.
 * Unlike an action it is not a leaf; it carries its actions in children, the
 * ADR-0002 default slot, as a homogeneous array of Action and nested ActionGroup
 * nodes.
 *
 * Nesting is a labelled section, never a submenu in v1 (D2). A nested group
 * renders as a labelled section inside the same menu, so nesting is capped at a
 * top level group plus one section level: a section carries actions only, not a
 * further group. Emptiness is author misuse and fails fast: an empty group and
 * an empty section both throw at construction, in the same spirit as the
 * action's url()/action() guard.
 *
 * Its label() sets the visible trigger text on a top level group and names the
 * section header on a nested one, its text also becoming the accessible name;
 * position, not a second method, decides the role.
 */
final class ActionGroup extends Component
{
    use HasLabel;

    /**
     * The group's own entries. The base tree stores them as children too, but a
     * typed reference here lets a parent group inspect a section's contents to
     * enforce the nesting cap.
     *
     * @var list<Action|ActionGroup>
     */
    private array $actions = [];

    /**
     * A section suppresses the trigger chrome bag, since a section has no
     * trigger of its own; the parent group marks its section children.
     */
    private bool $isSection = false;

    /**
     * The array factory mirrors Filament's ActionGroup::make([...]). Each entry
     * is an ordinary ADR-0008 Action or a nested ActionGroup section, so a group
     * reuses the whole action vocabulary rather than a parallel one.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public static function make(array $actions = []): static
    {
        $group = self::instantiate();
        $group->schema($actions);
        $group->configure();

        return $group;
    }

    /**
     * Actions travel in the default slot (children). Routing make() through the
     * base schema() keeps one storage for the tree, and overriding it here means
     * the group's construction guards run on every entry point rather than only
     * on make(). Each nested group is a section, so it is marked to suppress its
     * own trigger chrome.
     *
     * @param  array<Action|ActionGroup>  $components
     */
    public function schema(array $components): static
    {
        $this->assertValidActions($components);

        $this->actions = array_values($components);

        foreach ($this->actions as $component) {
            if ($component instanceof self) {
                $component->isSection = true;
            }
        }

        return parent::schema($this->actions);
    }

    /**
     * The group's actions' placeholder candidates, recursing through sections
     * (ADR-0015 D5), for the table registration guards. Read from the builders
     * so registration never serializes a schema (ADR-0031 D6).
     *
     * @return list<string>
     */
    public function placeholderCandidates(): array
    {
        $candidates = [];

        foreach ($this->actions as $action) {
            $candidates = [...$candidates, ...$action->placeholderCandidates()];
        }

        return $candidates;
    }

    /**
     * Forwards the registration context's placeholder rules to every entry, at
     * any section depth, so a grouped action's resolved Closure is scanned by
     * the same rules as a flat one (ADR-0017 amendment 2026-07-25).
     */
    public function placeholderScope(PlaceholderScope $scope): static
    {
        foreach ($this->actions as $action) {
            $action->placeholderScope($scope);
        }

        return $this;
    }

    /**
     * Whether the group carries a bulk action, at any section depth. What makes
     * a table selectable (ADR-0019 D2), detected on the builders so detection
     * never serializes a schema.
     */
    public function containsBulkAction(): bool
    {
        foreach ($this->actions as $action) {
            if ($action instanceof BulkAction) {
                return true;
            }

            if ($action instanceof self && $action->containsBulkAction()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refused: the trigger is drawn from label() alone, and an action group
     * has no icon() API either, so suppressing the label would leave an
     * invisible trigger with nothing to render in its place. Same cause as
     * Action's refusal, since the group's trigger is itself a button.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() has no renderer support on an action group: its trigger is drawn from label() and an action group has no icon() API either, so hiding the label would leave an invisible trigger. An icon surface on the action vocabulary has to land first.');
    }

    /**
     * The trigger's accessible name is node owned chrome (ADR-0014): resolved
     * through trans() at serialization and always present on a triggered group,
     * travelling in a translations bag under openMenu, the same setterless chrome
     * pattern the table uses. A section has no trigger, so it carries no bag; a
     * visible text trigger still carries it so the icon and text cases share one
     * serialization path, and the renderer prefers the visible label when set.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (! $this->isSection) {
            $props['translations'] = ['openMenu' => $this->chrome('actions.open_menu')];
        }

        return $props;
    }

    protected function type(): string
    {
        return 'action-group';
    }

    /**
     * A group whose children are all hidden by ADR-0017 visibility filtering
     * contributes nothing, so it omits its own node instead of rendering an
     * empty trigger. The same rule collapses an all hidden section, dropping
     * its label and separator while its visible siblings remain.
     */
    public function isVisible(): bool
    {
        return parent::isVisible() && $this->hasVisibleAction();
    }

    private function hasVisibleAction(): bool
    {
        foreach ($this->actions as $action) {
            if ($action->isVisible()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The construction guards for D2. A group holds at least one entry, each an
     * Action or a nested ActionGroup section; a section holds actions only, so a
     * nested group inside a section exceeds the one section level cap and throws.
     * A section's own emptiness is caught by its own make(), so a group whose
     * only children are sections always carries content. The element type is
     * left open so the wrong-type guard below stays a real runtime check rather
     * than dead code the declared type would rule out.
     *
     * @param  array<mixed>  $components
     */
    private function assertValidActions(array $components): void
    {
        if ($components === []) {
            throw new InvalidArgumentException('An action group must contain at least one action.');
        }

        foreach ($components as $component) {
            if ($component instanceof Action) {
                continue;
            }

            if ($component instanceof self) {
                $component->assertNoNestedGroup();

                continue;
            }

            throw new InvalidArgumentException(sprintf(
                'An action group contains only actions and nested groups, but got %s.',
                get_debug_type($component),
            ));
        }
    }

    /**
     * A section carries actions only. A group nested inside it would render a
     * submenu, which v1 does not support, so it is rejected at the one section
     * level cap. Reading the sibling section's own entries is legal here because
     * PHP privacy is class scoped, not instance scoped.
     */
    private function assertNoNestedGroup(): void
    {
        foreach ($this->actions as $action) {
            if ($action instanceof self) {
                throw new InvalidArgumentException('An action group nests at most one section level; a section cannot contain another group.');
            }
        }
    }
}
