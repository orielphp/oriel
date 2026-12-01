<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\ActionGroup;
use Oriel\Oriel\Schema\Components\ExportAction;
use Oriel\Oriel\Schema\Components\ExportBulkAction;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\RecordActionsPosition;
use Oriel\Oriel\Schema\Support\PlaceholderScope;

/**
 * The guard that a row action's url or action carries only `{key}`, through groups too.
 */
trait HasRecordActions
{
    /** @var list<Action|ActionGroup> */
    private array $recordActions = [];

    /** @var (Closure(Action): mixed)|null */
    private ?Closure $modifyUngroupedRecordActionsUsing = null;

    private RecordActionsPosition|Closure|null $recordActionsPosition = null;

    private Alignment|Closure|null $recordActionsAlignment = null;

    private string|Closure|null $recordActionsColumnLabel = null;

    /**
     * The actions column's heading, which the header draws as an assistive-only label. Null, or a
     * value that resolves to nothing, keeps the translated default.
     */
    public function recordActionsColumnLabel(string|Closure|null $label): static
    {
        $this->recordActionsColumnLabel = $label;

        return $this;
    }

    /** Null while the translated default applies. */
    private function resolvedRecordActionsColumnLabel(): ?string
    {
        $label = $this->evaluate($this->recordActionsColumnLabel);

        return is_string($label) && $label !== '' ? $label : null;
    }

    /**
     * A string is accepted too, as in v5. `after-cells` is refused by name: it equals
     * `after-columns` while the selection cell is always leading.
     */
    public function recordActionsPosition(RecordActionsPosition|string|Closure|null $position): static
    {
        if (is_string($position)) {
            if ($position === RecordActionsPosition::REFUSED_AFTER_CELLS) {
                throw new InvalidArgumentException(sprintf(
                    'The record actions position "%s" is not offered: it differs from "%s" only when the checkbox moves to the trailing edge, which needs Filament\'s separate RecordCheckboxPosition, and Oriel\'s selection cell is always leading. Setting it would select a case that silently equals another one.',
                    RecordActionsPosition::REFUSED_AFTER_CELLS,
                    RecordActionsPosition::AfterColumns->value,
                ));
            }

            $resolved = RecordActionsPosition::tryFrom($position);

            if ($resolved === null) {
                throw new InvalidArgumentException(sprintf(
                    'The record actions position "%s" is not one of %s.',
                    $position,
                    implode(', ', array_map(static fn (RecordActionsPosition $case): string => $case->value, RecordActionsPosition::cases())),
                ));
            }

            $position = $resolved;
        }

        $this->recordActionsPosition = $position;

        return $this;
    }

    /**
     * Defaults by render mode, as in v5: trailing on a classic table, after the content in
     * columns-layout.
     */
    public function getRecordActionsPosition(): RecordActionsPosition
    {
        $position = $this->evaluate($this->recordActionsPosition);

        if ($position instanceof RecordActionsPosition) {
            return $position;
        }

        return $this->defaultRecordActionsPosition();
    }

    private function defaultRecordActionsPosition(): RecordActionsPosition
    {
        return $this->hasColumnsLayout()
            ? RecordActionsPosition::AfterContent
            : RecordActionsPosition::AfterColumns;
    }

    /**
     * Separate from the position, as in v5. The shared Alignment vocabulary: the renderer maps
     * start, center and end, and folds left and right as in v5.
     */
    public function recordActionsAlignment(Alignment|string|Closure|null $alignment): static
    {
        if (is_string($alignment)) {
            $alignment = Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf(
                'The record actions alignment must be one of %s, got "%s".',
                implode(', ', array_map(static fn (Alignment $case): string => $case->value, Alignment::cases())),
                $alignment,
            ));
        }

        $this->recordActionsAlignment = $alignment;

        return $this;
    }

    /**
     * Defaults by position; a leading cell hugs the start edge.
     */
    public function getRecordActionsAlignment(): Alignment
    {
        $alignment = $this->evaluate($this->recordActionsAlignment);

        return $alignment instanceof Alignment ? $alignment : $this->defaultRecordActionsAlignment();
    }

    private function defaultRecordActionsAlignment(): Alignment
    {
        return in_array($this->getRecordActionsPosition(), [
            RecordActionsPosition::BeforeCells,
            RecordActionsPosition::BeforeColumns,
        ], true) ? Alignment::Start : Alignment::End;
    }

    /**
     * Refused rather than coerced, as striped(), toggleable() and fixed() are in this mode. Rerun
     * at serialization, since columns() may come later.
     */
    private function guardRecordActionsPosition(): void
    {
        $declared = $this->evaluate($this->recordActionsPosition);

        if (! $declared instanceof RecordActionsPosition) {
            return;
        }

        if ($this->hasColumnsLayout() && $declared->needsTableCells()) {
            throw new InvalidArgumentException(sprintf(
                'This table declares layout columns and asks for record actions at "%s": columns-layout mode renders no table cells, so there is no cell edge to put them on. Use "%s" or "%s", which both mean something in this mode.',
                $declared->value,
                RecordActionsPosition::BeforeColumns->value,
                RecordActionsPosition::AfterContent->value,
            ));
        }

        if (! $this->hasColumnsLayout() && $declared === RecordActionsPosition::AfterContent) {
            throw new InvalidArgumentException(sprintf(
                'This table asks for record actions at "%s", which is the columns-layout position: a classic table row has cells rather than a content flow to sit after. Use "%s" for the trailing cell.',
                RecordActionsPosition::AfterContent->value,
                RecordActionsPosition::AfterColumns->value,
            ));
        }
    }

    /**
     * Every row draws its own trigger and each binds the one shared Mousetrap, where a repeated
     * combo replaces the earlier bind and a row leaving the page unbinds the combo for the rest:
     * the key would fire the last row drawn. Rerun at serialization, since a modifier or a later
     * chained call may bind one.
     */
    private function assertRecordActionsBindNoKeys(): void
    {
        foreach ($this->recordActions as $action) {
            if ($action->carriesKeyBindings()) {
                throw new InvalidArgumentException('A row action cannot carry keyBindings(): every row draws its own trigger and all of them bind the one page-wide key, so the key would fire the last row drawn and a row leaving the page would unbind it for the rest. Bind the key on a header or toolbar action, or on the action inside the row\'s modal.');
            }
        }
    }

    /**
     * Defined once for the table; a url() or action() may carry `{key}`, substituted per row by
     * the renderer. Any other placeholder is refused here, through groups too.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function recordActions(array $actions): static
    {
        $this->recordActions = [];

        return $this->pushRecordActions($actions);
    }

    /**
     * recordActions() resets and delegates here, as in v5.
     *
     * @param  array<Action|ActionGroup>  $actions
     */
    public function pushRecordActions(array $actions): static
    {
        foreach (array_values($actions) as $action) {
            $this->assertOnlyKeyPlaceholder($action);
            $action->askedPerRow();
            $action->placeholderScope(PlaceholderScope::Row, asksOuterRow: $this->asksOuterRow, tableInRowModal: $this->drawnInRowModal);

            if ($this->modifyUngroupedRecordActionsUsing !== null && ! $action instanceof ActionGroup) {
                ($this->modifyUngroupedRecordActionsUsing)($action);

                // The modifier may have set a url, action or prefill, so placeholders are
                // rechecked.
                $this->assertOnlyKeyPlaceholder($action);
            }

            $this->recordActions[] = $action;
            $this->assertRecordVisibilityIsAddressable();
        }

        return $this;
    }

    /**
     * Anything that varies by record, at any depth of a group, needs a unique key, since its
     * variation is a key on the row; one with neither a key nor a literal label to derive it from,
     * or a duplicate, is refused across every push. Rerun at serialization, since a condition or a
     * key may be chained after the push.
     */
    private function assertRecordVisibilityIsAddressable(): void
    {
        self::keyUnnamedGroupsByPosition($this->recordActions, 'action-group');
        $everything = self::flattenRecordActions($this->recordActions);

        foreach ($everything as $action) {
            if (! $action->hasRecordVisibility() && ! ($action instanceof Action && ($action->resolvesUrlPerRow() || $action->resolvesChromePerRow()))) {
                continue;
            }

            $key = $action->deriveKey();

            if ($key === null) {
                throw new InvalidArgumentException(sprintf(
                    'A row action that varies by record must carry key(), because a row names the actions it hides rather than changing the action itself. Give the %s a key() or a literal label to derive one from.',
                    $action instanceof ActionGroup ? 'group' : 'action',
                ));
            }

            $sharing = array_filter($everything, static fn (Action|ActionGroup $other): bool => $other->keyValue() === $key);

            if (count($sharing) > 1) {
                throw new InvalidArgumentException(sprintf(
                    'Two row actions share the key "%s", so a row could not say which of them it hides. Row action keys must be unique within a table, groups and their members included.',
                    $key,
                ));
            }
        }
    }

    /**
     * v5's group needs no key, so one with neither a key nor a literal label that varies by record
     * is keyed by its position among the row actions, the same on every rebuild of the table.
     *
     * @param  array<Component>  $actions
     */
    private static function keyUnnamedGroupsByPosition(array $actions, string $prefix): void
    {
        foreach (array_values($actions) as $index => $action) {
            if (! $action instanceof ActionGroup) {
                continue;
            }

            $key = $prefix.'-'.$index;

            if ($action->hasRecordVisibility() && $action->deriveKey() === null) {
                $action->key($key);
            }

            self::keyUnnamedGroupsByPosition($action->componentChildren(), $key);
        }
    }

    /** One key names one action in a scope; the later would silently replace the earlier. */
    private function assertActionKeysAreUnique(): void
    {
        $exports = array_values(array_filter(
            self::flattenRecordActions([...$this->headerActions, ...$this->toolbarActions, ...$this->pageHeaderActions]),
            static fn (Action|ActionGroup $action): bool => $action instanceof ExportAction || $action instanceof ExportBulkAction,
        ));

        foreach ([
            'header' => $this->headerActions,
            'toolbar' => $this->toolbarActions,
            'row' => $this->recordActions,
        ] as $scope => $actions) {
            $this->assertKeysAreUnique($scope, self::flattenRecordActions($actions));
        }

        $this->assertKeysAreUnique('export', $exports);
    }

    /** @param  list<Action|ActionGroup>  $actions */
    private function assertKeysAreUnique(string $scope, array $actions): void
    {
        $seen = [];

        foreach ($actions as $action) {
            $key = $action->keyValue();

            if ($key === null) {
                continue;
            }

            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf(
                    'Two %s actions share the key "%s", so one would silently replace the other. Give one of them a distinct key().',
                    $scope,
                    $key,
                ));
            }

            $seen[$key] = true;
        }
    }

    /**
     * The top-level state keys the row actions prefilling from $path for the row $key draw, as
     * one union, or null when no row action prefills from it.
     *
     * @return list<string>|null
     */
    public function prefillStateKeys(string $path, string $key): ?array
    {
        $keys = null;

        foreach (self::flattenRecordActions($this->recordActions) as $action) {
            if ($action instanceof Action && $action->prefillsFrom($path, $key)) {
                $keys = [...$keys ?? [], ...$action->drawnStateKeys()];
            }
        }

        return $keys === null ? null : array_values(array_unique($keys));
    }

    /**
     * @param  array<Component>  $actions
     * @return list<Action|ActionGroup>
     */
    private static function flattenRecordActions(array $actions): array
    {
        $flat = [];

        foreach ($actions as $action) {
            if (! $action instanceof Action && ! $action instanceof ActionGroup) {
                continue;
            }

            $flat[] = $action;

            if ($action instanceof ActionGroup) {
                array_push($flat, ...self::flattenRecordActions($action->componentChildren()));
            }
        }

        return $flat;
    }

    /**
     * The closure receives each ungrouped action as declared and mutates it through its setters.
     * Groups and their children are skipped, as in v5. With Table::configureUsing() it gives every
     * table's row actions a house style. The return value is discarded, as in v5.
     *
     * @param  (Closure(Action): mixed)|null  $callback
     */
    public function modifyUngroupedRecordActionsUsing(?Closure $callback): static
    {
        $this->modifyUngroupedRecordActionsUsing = $callback;

        return $this;
    }

    /**
     * Read from the builders, so registration never serializes a modal schema (a relationship
     * select has no model yet). A closure is checked on its resolved string at serialization.
     */
    private function assertOnlyKeyPlaceholder(Action|ActionGroup $action): void
    {
        foreach ($action->placeholderCandidates() as $value) {
            PlaceholderScope::Row->assert($value);
        }
    }
}
