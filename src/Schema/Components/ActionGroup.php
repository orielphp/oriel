<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\HasTriggerChrome;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Schema\Support\DropdownVocabulary;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * Actions behind one dropdown trigger. A nested group opens a submenu; dropdown(false) flattens it
 * into a divided block, and, as in v5, buttonGroup() draws a root group's actions inline as one
 * segmented run.
 */
final class ActionGroup extends Component
{
    use HasLabel;
    use HasTriggerChrome;

    /**
     * @var list<Action|ActionGroup>
     */
    private array $actions = [];

    /**
     * Only a root group carries the localized openMenu chrome bag: a submenu
     * is always named by its own label, and a flattened group has no trigger.
     */
    private bool $isNested = false;

    /** True keeps the group's own flyout; false flattens it into the parent's menu. */
    private bool|Closure $hasDropdown = true;

    private string|Closure|null $dropdownPlacement = null;

    private bool|Closure $dropdownAutoPlacement = false;

    private Width|Closure|null $dropdownWidth = null;

    private string|Closure|null $dropdownMaxHeight = null;

    private int|Closure|null $dropdownOffset = null;

    private bool $iconButton = false;

    private bool|Closure $buttonGroup = false;

    private ?self $group = null;

    /**
     * @param  array<Action|ActionGroup>  $actions
     */
    #[\Override]
    public static function make(array $actions = []): static
    {
        $group = self::instantiate();
        $group->schema($actions);
        $group->configure();

        return $group;
    }

    /**
     * v5's name for schema().
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function actions(array $actions): static
    {
        return $this->schema($actions);
    }

    /**
     * @param  array<Action|ActionGroup>  $components
     */
    #[\Override]
    public function schema(array $components): static
    {
        $this->assertValidActions($components);

        $this->actions = array_values($components);

        foreach ($this->actions as $component) {
            if ($component instanceof self) {
                $component->isNested = true;
            } else {
                $component->drawnInMenuOf($this);
            }
        }

        return parent::schema($this->actions);
    }

    /**
     * Splits v5's single Floating UI placement string: the vendored dropdown takes a side and an
     * alignment separately.
     */
    public function dropdownPlacement(string|Closure $placement): static
    {
        if (is_string($placement)) {
            DropdownVocabulary::normalizePlacement($placement);
        }

        $this->dropdownPlacement = $placement;
        $this->dropdownAutoPlacement = false;

        return $this;
    }

    /**
     * A flag rather than a placement value: the vendored dropdown expresses it as collision
     * behaviour.
     */
    public function dropdownAutoPlacement(bool|Closure $condition = true): static
    {
        $this->dropdownAutoPlacement = $condition;

        return $this;
    }

    /**
     * Bounded width classes only: the vendored panel's width is a CSS custom property a plain
     * class cannot beat.
     */
    public function dropdownWidth(Width|Closure $width): static
    {
        $this->dropdownWidth = $width;

        return $this;
    }

    /** A verbatim CSS length the menu scrolls past; tighter than the panel's own viewport cap. */
    public function dropdownMaxHeight(string|Closure $height): static
    {
        $this->dropdownMaxHeight = $height;

        return $this;
    }

    public function dropdownOffset(int|Closure $offset): static
    {
        if (is_int($offset)) {
            self::assertOffset($offset);
        }

        $this->dropdownOffset = $offset;

        return $this;
    }

    private static function assertOffset(mixed $offset): int
    {
        if (! is_int($offset) || $offset < 0) {
            throw new InvalidArgumentException(sprintf('A dropdown offset is a gap in pixels and cannot be negative, got %s.', var_export($offset, true)));
        }

        return $offset;
    }

    /**
     * Draws a labelled trigger as an icon alone, the icon() or the ellipsis, with the label as its
     * accessible name and default tooltip. A trigger with no label is one already.
     */
    public function iconButton(): static
    {
        $this->iconButton = true;

        return $this;
    }

    public function buttonGroup(bool|Closure $condition = true): static
    {
        $this->buttonGroup = $condition;

        return $this;
    }

    /**
     * Whether its actions are menu items rather than buttonGroup() buttons.
     *
     * @internal
     */
    public function drawsMenu(): bool
    {
        return ! (bool) $this->evaluate($this->buttonGroup);
    }

    public function dropdown(bool|Closure $condition = true): static
    {
        $this->hasDropdown = $condition;

        return $this;
    }

    /**
     * Read from the builders so registration never serializes a schema.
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

    /** @param  Closure(Action): void  $callback  runs for every action, at any depth */
    public function eachAction(Closure $callback): void
    {
        foreach ($this->actions as $action) {
            $action instanceof self ? $action->eachAction($callback) : $callback($action);
        }
    }

    /** Forwards a default record to every entry, as a record page hands its header actions. */
    public function recordUnlessSet(?Model $record): static
    {
        foreach ($this->actions as $action) {
            $action->recordUnlessSet($record);
        }

        return $this;
    }

    /**
     * Forwards the placeholder rules to every entry so a grouped action's Closure is scanned like
     * a flat one.
     */
    public function placeholderScope(PlaceholderScope $scope, ?Action $opener = null, bool|Closure $pathAsksRecord = false, bool|Closure $asksOuterRow = false, bool $tableInRowModal = false): static
    {
        // The group is drawn with the record its opener lends, so its own visibility reads it too.
        $asks = fn (): bool => Action::asked($pathAsksRecord) || ($opener !== null && $this->visibilityReadsRecord());

        foreach ($this->actions as $action) {
            $action->placeholderScope($scope, $opener, $asks, $asksOuterRow, $tableInRowModal);
        }

        return $this;
    }

    /** Whether the group carries a bulk action, at any depth (a visible one, with `$visibleOnly`); makes a table selectable. */
    public function containsBulkAction(bool $visibleOnly = false): bool
    {
        foreach ($this->actions as $action) {
            if ($action instanceof BulkAction && (! $visibleOnly || $action->isVisible())) {
                return true;
            }

            if ($action instanceof self && (! $visibleOnly || $action->isVisible()) && $action->containsBulkAction($visibleOnly)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Refused: iconButton() is the icon-only trigger, with its label kept as the accessible name.
     */
    public function hiddenLabel(bool|Closure $condition = true): static
    {
        throw new InvalidArgumentException('hiddenLabel() is not supported on an action group. For an icon-only trigger call iconButton(), with icon() to replace the ellipsis: the label stays the accessible name.');
    }

    /**
     * On the group's trigger: the root group's menu button, or a nested group's submenu trigger. A
     * RAW bag. A flattened group draws no trigger, so it refuses the bag. Attributes for the
     * wrapper around trigger and panel are refused: the dropdown's root here is renderless, so
     * there is no element to land on.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('trigger', $attributes, $merge);
    }

    /**
     * Only a root group carries the openMenu name bag; a nested group is named by its required
     * label.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $hasDropdown = (bool) $this->evaluate($this->hasDropdown);
        $buttonGroup = (bool) $this->evaluate($this->buttonGroup);

        $this->assertFlatteningIsNested($hasDropdown);
        $this->assertNestedGroupIsNamed($hasDropdown, $props);
        $this->assertButtonGroupHoldsButtons($buttonGroup);

        // What draws no trigger and no menu, and the setter to drop to get them back. A button
        // group says it draws inline.
        [$subject, $setter] = match (true) {
            $buttonGroup => ['A button group draws its actions inline and has', 'buttonGroup()'],
            ! $hasDropdown => ['A flattened action group draws', 'dropdown(false)'],
            default => [null, null],
        };

        if (! $this->isNested && $subject === null) {
            $props['translations'] = ['openMenu' => $this->chrome('actions.open_menu')];
        }

        if (! $hasDropdown) {
            $props['dropdown'] = false;
        }

        if ($subject !== null && $this->hasExtraAttributeSlot('trigger')) {
            throw new InvalidArgumentException(sprintf('%s no trigger, so extraAttributes() would reach nothing. Drop %s, or drop the attributes.', $subject, $setter));
        }

        $attributes = $this->resolvedExtraAttributes('trigger');

        if ($attributes !== []) {
            $props['extraAttributes'] = (object) $attributes;
        }

        $props += $this->dropdownGeometryProps($subject, $setter);

        if ($subject !== null && ($this->declaresTriggerChrome() || $this->iconButton)) {
            throw new InvalidArgumentException(sprintf('%s no trigger, so its icon(), iconPosition(), iconButton(), size() and tooltip() would reach nothing. Drop %s, or drop them.', $subject, $setter));
        }

        $labelled = is_string($props['label'] ?? null) && $props['label'] !== '';
        $iconButton = $this->iconButton && $labelled;

        if ($iconButton) {
            $props['variant'] = 'iconButton';
        }

        $props += $this->triggerChromeProps(! $labelled || $iconButton);

        if ($buttonGroup) {
            $props['buttonGroup'] = true;
        }

        return $props;
    }

    /**
     * Refused on a flattened group or a button group, which draw no panel, rather than silently
     * dropped.
     *
     * @return array<string, mixed>
     */
    private function dropdownGeometryProps(?string $subject, ?string $setter): array
    {
        $geometry = [];
        $placement = $this->evaluate($this->dropdownPlacement);

        if ($placement !== null) {
            if (! is_string($placement)) {
                throw new InvalidArgumentException(sprintf('A dropdownPlacement() closure returns a placement string such as "bottom-start", got %s.', get_debug_type($placement)));
            }

            [$side, $align] = DropdownVocabulary::normalizePlacement($placement);

            $geometry['dropdownSide'] = $side;

            if ($align !== 'center') {
                $geometry['dropdownAlign'] = $align;
            }
        }

        if ((bool) $this->evaluate($this->dropdownAutoPlacement)) {
            $geometry['dropdownAutoPlacement'] = true;
        }

        $width = $this->evaluate($this->dropdownWidth);

        if ($width instanceof Width) {
            $geometry['dropdownWidth'] = $width->value;
        }

        $maxHeight = $this->evaluate($this->dropdownMaxHeight);

        if ($maxHeight !== null) {
            $geometry['dropdownMaxHeight'] = $maxHeight;
        }

        $offset = $this->evaluate($this->dropdownOffset);

        if ($offset !== null) {
            $geometry['dropdownOffset'] = self::assertOffset($offset);
        }

        if ($geometry !== [] && $subject !== null) {
            throw new InvalidArgumentException(sprintf('%s no menu, so its geometry (%s) would reach nothing. Drop %s, or drop the geometry.', $subject, implode(', ', array_keys($geometry)), $setter));
        }

        return $geometry;
    }

    /**
     * A root dropdown(false) would render the actions inline with no trigger, which has no node, so
     * it is refused. Listing the actions without a group renders the same.
     */
    private function assertFlatteningIsNested(bool $hasDropdown): void
    {
        if ($hasDropdown || $this->isNested) {
            return;
        }

        throw new InvalidArgumentException('dropdown(false) flattens a NESTED group into the menu of the group that holds it, so it needs a parent group. On a root group there is nothing to flatten into: list the actions in the parent schema (or in toolbarActions()) directly, which renders identically.');
    }

    /**
     * As in v5, a button group draws its entries as buttons, so a nested group inside one is a menu
     * trigger in the run: there is no menu for a dropdown(false) entry to flatten into, and a bulk
     * action would turn the group into the selection's bulk menu.
     */
    private function assertButtonGroupHoldsButtons(bool $buttonGroup): void
    {
        if ($buttonGroup && $this->isNested) {
            throw new InvalidArgumentException('buttonGroup() draws a root group inline as one segmented run; a nested group is a submenu or its own trigger inside the run. Call buttonGroup() on the outer group.');
        }

        if (! $buttonGroup) {
            return;
        }

        foreach ($this->actions as $action) {
            if ($action instanceof self && ! (bool) $action->evaluate($action->hasDropdown)) {
                throw new InvalidArgumentException('A button group draws each entry as a button, so a dropdown(false) group inside it has no menu to flatten into. List its actions in the button group directly.');
            }
        }

        if ($this->containsBulkAction()) {
            throw new InvalidArgumentException('A button group cannot hold a bulk action: a group carrying one draws as the selection\'s bulk menu. Keep the bulk actions in a group of their own.');
        }
    }

    /**
     * A submenu needs a label to be readable, and a flattened group renders no heading, so a label
     * there would be dropped. Both are refused.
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

    #[\Override]
    protected function type(): string
    {
        return 'action-group';
    }

    /** A group whose children are all hidden contributes nothing, so it omits its own node. */
    #[\Override]
    public function isVisible(): bool
    {
        return parent::isVisible() && $this->hasVisibleAction();
    }

    private function hasVisibleAction(): bool
    {
        return array_any($this->actions, static fn (Action|ActionGroup $action): bool => $action->isVisible());
    }

    /**
     * Every entry is asked per row with the group, since the group hides only when none is left.
     */
    #[\Override]
    public function askedPerRow(): static
    {
        parent::askedPerRow();

        foreach ($this->actions as $action) {
            $action->askedPerRow();
            $action->within($this);
        }

        return $this;
    }

    /** @internal */
    public function within(self $group): static
    {
        $this->group = $group;

        return $this;
    }

    /**
     * Whether this group, or one around it, is hidden for a row by a condition of its own. What it
     * holds is then not mountable for that row, whatever the member itself reads.
     *
     * @internal
     */
    public function hidesPerRow(): bool
    {
        return $this->isAskedPerRow() || ($this->group?->hidesPerRow() ?? false);
    }

    /** Whether any entry, at any depth, binds a key. */
    public function carriesKeyBindings(): bool
    {
        return array_any($this->actions, static fn (Action|ActionGroup $action): bool => $action->carriesKeyBindings());
    }

    /**
     * The key, derived from a literal label where none was set, as Action::deriveKey() does.
     *
     * @internal
     */
    public function deriveKey(): ?string
    {
        $label = $this->propValue('label');
        $slug = is_string($label) ? Str::slug($label) : '';

        return $this->keyValue() ?? ($slug === '' ? null : $this->key($slug)->keyValue());
    }

    /** Whether anything in this group, at any depth, asks a per-record question. */
    public function hasRecordVisibility(): bool
    {
        if ($this->isAskedPerRow()) {
            return true;
        }

        return array_any($this->actions, static fn (Action|ActionGroup $action): bool => $action->hasRecordVisibility());
    }

    /** @internal */
    public function isVisibleForRecordWithParents(mixed $record): bool
    {
        return $this->isVisibleForRecord($record) && ($this->group?->isVisibleForRecordWithParents($record) ?? true);
    }

    /** Otherwise a row whose children are all hidden would draw a trigger onto an empty menu. */
    public function isVisibleForRecord(mixed $record): bool
    {
        if (! $this->hasRecordVisibility()) {
            return true;
        }

        if (! $this->recordConditionsHold($record)) {
            return false;
        }

        return array_any($this->actions, static fn (Action|ActionGroup $action): bool => $action->isVisible() && $action->isVisibleForRecord($record));
    }

    /**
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
