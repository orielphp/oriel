<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\DropdownVocabulary;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * A group node (ADR-0015): it collects actions behind one dropdown trigger and
 * may appear anywhere an action can, including inside a table's recordActions.
 * Unlike an action it is not a leaf; it carries its actions in children, the
 * ADR-0002 default slot, as a homogeneous array of Action and nested ActionGroup
 * nodes.
 *
 * Nesting is a SUBMENU (ADR-0050 D3, BREAKING, superseding ADR-0015 D2). A
 * nested group opens its own flyout from inside the parent menu, which is
 * Filament v5's own default reading: `ActionGroup::toEmbeddedHtml()` keeps a
 * nested group as a single entry and renders it through its own `toHtml()`,
 * emitting a complete nested dropdown with its own trigger and panel
 * (`actions/src/ActionGroup.php:494-512`, `:554-560`, verified at v5.7.5).
 * Depth is unbounded, as v5's recursion is. `dropdown(false)` flattens a nested
 * group into its parent's menu as an unlabelled divided block, which is again
 * v5-literal: v5's flatten appends the child actions as a bare list with a CSS
 * divider and no heading, so a flattened group carries no label and declaring
 * one throws.
 *
 * Emptiness is author misuse and fails fast: an empty group throws at
 * construction, in the same spirit as the action's url()/action() guard.
 *
 * Its label() sets the visible trigger text, on a root group and on a submenu
 * alike, and that text is also the accessible name. A root group may omit it
 * and fall back to the ellipsis trigger with a localized name; a submenu
 * cannot, because a nameless entry inside a menu has nothing to draw.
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
     * Whether this group sits inside another group. Only a ROOT group carries
     * the localized openMenu chrome bag, because only a root group can fall
     * back to the nameless ellipsis trigger; a submenu is always named by its
     * own label and a flattened group has no trigger at all. The parent marks
     * its children, so the flag is positional exactly as the old section
     * reading was.
     */
    private bool $isNested = false;

    /**
     * v5's own flag and default (`Actions\Concerns\HasDropdown::$hasDropdown`
     * is `true`), evaluated at serialization per ADR-0017 D2. True keeps the
     * group's own flyout; false flattens it into the parent's menu.
     */
    private bool|Closure $hasDropdown = true;

    /** ADR-0082: the dropdown's own geometry and the trigger's tooltip. */
    private ?string $dropdownSide = null;

    private ?string $dropdownAlign = null;

    private bool $dropdownAutoPlacement = false;

    private ?Width $dropdownWidth = null;

    private ?string $dropdownMaxHeight = null;

    private ?int $dropdownOffset = null;

    private string|Closure|null $tooltip = null;

    private bool $buttonGroup = false;

    /**
     * The array factory mirrors Filament's ActionGroup::make([...]). Each entry
     * is an ordinary ADR-0008 Action or a nested ActionGroup section, so a group
     * reuses the whole action vocabulary rather than a parallel one.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public static function make(array $actions = []): static
    {
        $group = self::instantiate(); // self:: is correct here: the class is final, so there is no override to dispatch to
        $group->schema($actions);
        $group->configure();

        return $group;
    }

    /**
     * Actions travel in the default slot (children). Routing make() through the
     * base schema() keeps one storage for the tree, and overriding it here means
     * the group's construction guards run on every entry point rather than only
     * on make(). Each nested group is marked as such, which is what decides
     * whether it carries the openMenu chrome bag and whether its label is
     * mandatory.
     *
     * @param  array<Action|ActionGroup>  $components
     */
    public function schema(array $components): static
    {
        $this->assertValidActions($components);

        $this->actions = array_values($components);

        foreach ($this->actions as $component) {
            if ($component instanceof self) {
                $component->isNested = true;
            }
        }

        return parent::schema($this->actions);
    }

    /**
     * v5's `dropdown()`, name and semantics both (`HasDropdown::dropdown()`,
     * verified at v5.7.5). On a nested group, `dropdown(false)` flattens it
     * into the parent's menu as an unlabelled divided block instead of opening
     * its own submenu. Guarded at serialization rather than in the setter,
     * because nesting is decided by the PARENT's schema() call and either call
     * may come first, the same both-orders problem the prefill and keepOpen
     * guards solve.
     */
    /**
     * Where the menu opens relative to its trigger (ADR-0082). v5 takes one
     * Floating-UI placement string of the form `side` or `side-align`; this
     * takes the same spelling and SPLITS it, because the vendored dropdown's
     * own props are a side and an alignment rather than one token.
     *
     * Bounded by construction, like every other vocabulary in this package: the
     * renderer resolves each half through a literal table, so a value with no
     * row has nothing to become.
     */
    public function dropdownPlacement(string $placement): static
    {
        [$side, $align] = DropdownVocabulary::normalizePlacement($placement);

        $this->dropdownSide = $side;
        $this->dropdownAlign = $align;
        $this->dropdownAutoPlacement = false;

        return $this;
    }

    /**
     * Let the menu choose its own side when the declared one would run off the
     * viewport (ADR-0082). v5 spells this as a placement VALUE
     * (`dropdownPlacement('auto-placement')` plus `dropdownFlip(false)`); here
     * it is its own flag, because the vendored dropdown expresses it as a
     * collision behaviour rather than as a position, and hiding a behaviour
     * inside a position token is how a value ends up meaning two things.
     */
    public function dropdownAutoPlacement(bool $condition = true): static
    {
        $this->dropdownAutoPlacement = $condition;

        return $this;
    }

    /**
     * The menu's width, from the shared bounded vocabulary (ADR-0018 D4).
     *
     * THE PRECEDENT THAT BINDS THIS IS ADR-0063. Two picker geometry levers
     * were built and then SHED there when the visual pass found the menu
     * unusable at ~128px, because the vendored panel's width is a CSS custom
     * property a plain class does not beat, and they shipped the same day as
     * bounded literal width classes that do. That is exactly this panel's
     * anatomy (`w-(--reka-dropdown-menu-trigger-width)`), so this member ships
     * with a measured pass rather than as a prop.
     */
    public function dropdownWidth(Width $width): static
    {
        $this->dropdownWidth = $width;

        return $this;
    }

    /**
     * A ceiling on the menu's height, as a verbatim CSS length, past which it
     * scrolls. The vendored panel already caps itself at the available viewport
     * height; this is the author's tighter bound, and it is a bound rather than
     * a height exactly as v5's is.
     */
    public function dropdownMaxHeight(string $height): static
    {
        $this->dropdownMaxHeight = $height;

        return $this;
    }

    /** The gap in pixels between the trigger and the menu. */
    public function dropdownOffset(int $offset): static
    {
        if ($offset < 0) {
            throw new InvalidArgumentException(sprintf('A dropdown offset is a gap in pixels and cannot be negative, got %d.', $offset));
        }

        $this->dropdownOffset = $offset;

        return $this;
    }

    /**
     * A hover and focus tooltip on the TRIGGER (ADR-0082). Worth more here than
     * on most controls: the default trigger is an unlabelled ellipsis button,
     * so a tooltip is how an author says what the menu holds without spending
     * the width a label() would.
     */
    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    /**
     * Joins the trigger to the control beside it as one segmented button
     * (ADR-0082), v5's `buttonGroup()`.
     */
    public function buttonGroup(bool $condition = true): static
    {
        $this->buttonGroup = $condition;

        return $this;
    }

    public function dropdown(bool|Closure $condition = true): static
    {
        $this->hasDropdown = $condition;

        return $this;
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
     * through trans() at serialization and present on a ROOT group, travelling
     * in a translations bag under openMenu, the same setterless chrome pattern
     * the table uses. A root group with a visible text trigger still carries it
     * so the icon and text cases share one serialization path, and the renderer
     * prefers the visible label when set.
     *
     * A NESTED group carries no bag either way. A submenu's trigger is named by
     * its own mandatory label, and a flattened group has no trigger, so a bag
     * there would be dead weight on every nested node. Keeping it absent is
     * also what leaves the shipped nested-group fixtures byte-identical across
     * this breaking reshape: the same bytes now mean "submenu".
     *
     * `dropdown` reaches the wire only as the explicit `false`, the
     * true-defaulting-flag form RepeatableEntry::contained() established.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $hasDropdown = (bool) $this->evaluate($this->hasDropdown);

        $this->assertFlatteningIsNested($hasDropdown);
        $this->assertNestedGroupIsNamed($hasDropdown, $props);

        if (! $this->isNested) {
            $props['translations'] = ['openMenu' => $this->chrome('actions.open_menu')];
        }

        if (! $hasDropdown) {
            $props['dropdown'] = false;
        }

        $props += $this->dropdownGeometryProps($hasDropdown);

        $tooltip = $this->evaluate($this->tooltip);

        if (is_string($tooltip) && $tooltip !== '') {
            $props['tooltip'] = $tooltip;
        }

        if ($this->buttonGroup) {
            $props['buttonGroup'] = true;
        }

        return $props;
    }

    /**
     * The menu's geometry keys, each omitted at its default (ADR-0082).
     *
     * GUARDED ON THE DROPDOWN ITSELF. A flattened group draws no panel at all,
     * so a width or an offset on one would be a prop nothing reads, which is
     * the inert control this project refuses rather than tolerates. The refusal
     * is loud for the same reason `badgeColor()` without a badge is: silently
     * dropping it would leave an author believing a geometry they wrote is in
     * force somewhere.
     *
     * @return array<string, mixed>
     */
    private function dropdownGeometryProps(bool $hasDropdown): array
    {
        $geometry = [];

        if ($this->dropdownSide !== null) {
            $geometry['dropdownSide'] = $this->dropdownSide;
        }

        if ($this->dropdownAlign !== null && $this->dropdownAlign !== 'center') {
            $geometry['dropdownAlign'] = $this->dropdownAlign;
        }

        if ($this->dropdownAutoPlacement) {
            $geometry['dropdownAutoPlacement'] = true;
        }

        if ($this->dropdownWidth instanceof Width) {
            $geometry['dropdownWidth'] = $this->dropdownWidth->value;
        }

        if ($this->dropdownMaxHeight !== null) {
            $geometry['dropdownMaxHeight'] = $this->dropdownMaxHeight;
        }

        if ($this->dropdownOffset !== null) {
            $geometry['dropdownOffset'] = $this->dropdownOffset;
        }

        if ($geometry !== [] && ! $hasDropdown) {
            throw new InvalidArgumentException(sprintf('A flattened action group draws no menu, so its geometry (%s) would reach nothing. Drop dropdown(false), or drop the geometry.', implode(', ', array_keys($geometry))));
        }

        return $geometry;
    }

    /**
     * v5's `dropdown(false)` on a ROOT group renders its actions inline with no
     * trigger at all, a rendering mode Oriel has no node for. Refused rather
     * than accepted and ignored, since a silently-kept trigger is exactly the
     * inert control the parity doctrine says not to reproduce.
     *
     * A table's `toolbarActions()` group looks like a counter-example and is not
     * one. The renderer funnels every toolbar bulk action into one bulk-actions
     * menu, so such a group DOES draw inside a menu and the renderer would
     * happily flatten it, but the builder cannot tell that position apart from a
     * page-level group with its own trigger. It does not have to: flattening a
     * toolbar group means "put these actions in the toolbar's menu directly",
     * which is what listing them in `toolbarActions()` without the group already
     * does, byte for byte. So the call is redundant there rather than
     * unsupported, and it is refused on the same reasoning
     * BulkAction::accessSelectedRecords() is.
     */
    private function assertFlatteningIsNested(bool $hasDropdown): void
    {
        if ($hasDropdown || $this->isNested) {
            return;
        }

        throw new InvalidArgumentException('dropdown(false) flattens a NESTED group into the menu of the group that holds it, so it needs a parent group. On a root group there is nothing to flatten into: list the actions in the parent schema (or in toolbarActions()) directly, which renders identically.');
    }

    /**
     * A submenu's trigger is drawn from label() and nothing else, so a nameless
     * one would render an unreadable entry; a flattened group renders no
     * heading at all (v5-literal, ADR-0050 D3b), so a label declared on one
     * would be silently dropped. Both directions throw, which is also what
     * makes the ADR-0015 migration loud: a nested group that keeps its label is
     * now a submenu, and one that wants the old flat look drops the label and
     * calls dropdown(false).
     *
     * @param  array<string, mixed>  $props
     */
    private function assertNestedGroupIsNamed(bool $hasDropdown, array $props): void
    {
        if (! $this->isNested) {
            return;
        }

        $label = $props['label'] ?? null;
        $hasLabel = is_string($label) && $label !== '';

        if ($hasDropdown && ! $hasLabel) {
            throw new InvalidArgumentException('A nested action group renders as a submenu, whose trigger is drawn from label(), so it needs one. Call label(), or dropdown(false) to flatten it into the parent menu instead.');
        }

        if (! $hasDropdown && $hasLabel) {
            throw new InvalidArgumentException('dropdown(false) flattens a group into its parent menu as an unlabelled block (Filament v5\'s own reading), so its label() would never render. Drop the label(), or drop the dropdown(false) to keep it a submenu.');
        }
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
     * Whether anything in this group, at any depth, asks a per-record question
     * (ADR-0080 D1). Depth is unbounded (ADR-0050 D3a), so this recurses for
     * the same reason the visibility collapse above does.
     */
    public function hasRecordVisibility(): bool
    {
        foreach ($this->actions as $action) {
            if ($action->hasRecordVisibility()) {
                return true;
            }
        }

        return false;
    }

    /**
     * The per-record twin of the all-hidden collapse above, and the reason it
     * exists is the same defect one level down: a group whose every child is
     * hidden FOR THIS ROW would otherwise draw a live dropdown trigger opening
     * onto an empty menu. Deciding it here means the renderer never has to,
     * because the group's own key rides the row's hidden list exactly as a
     * bare action's would.
     *
     * A group that asks no per-record question at all is visible for every
     * record, which keeps a record-blind table free of reserved keys.
     */
    public function isVisibleForRecord(mixed $record): bool
    {
        if (! $this->hasRecordVisibility()) {
            return true;
        }

        foreach ($this->actions as $action) {
            if ($action->isVisible() && $action->isVisibleForRecord($record)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A group holds at least one entry, each an Action or a nested ActionGroup.
     * Depth is UNBOUNDED as of ADR-0050 D3a, matching v5's own recursion, so
     * the one-section-level cap this method used to enforce is gone; a nested
     * group's own emptiness is caught by its own make(). The element type is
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
            if ($component instanceof Action || $component instanceof self) {
                continue;
            }

            throw new InvalidArgumentException(sprintf(
                'An action group contains only actions and nested groups, but got %s.',
                get_debug_type($component),
            ));
        }
    }
}
