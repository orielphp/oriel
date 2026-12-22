<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\ModalTableSelect;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Components\Fields\Select;
use Oriel\Oriel\Schema\Contracts\CanSaveThroughRelationship;

/**
 * The shared select-field walker behind the async options plumbing. A Form walks its schema and a
 * Table its action schemas, to hand relationship selects their model context, inject the resource
 * options URL into async-searchable fields, and find the field the options route was asked for. It
 * walks through the internal accessors (componentChildren, slotComponents), so nothing public
 * widens on Component.
 */
trait FindsSelectFields
{
    /**
     * Every Select in the given subtrees, in document order.
     *
     * @param  list<Component>  $components
     * @return list<Select>
     */
    private function selectFieldsIn(array $components): array
    {
        $selects = [];

        Component::walkComponents($components, static function (Component $component) use (&$selects): ?bool {
            if (! $component instanceof Select) {
                return null;
            }

            $selects[] = $component;

            return false;
        });

        return $selects;
    }

    /**
     * The selects an options request may be answered for: selectFieldsIn() without any select, or
     * any component above one, that the page hides or disables. A hidden field's option labels are
     * not the reader's to enumerate, so the route answers as the mount does.
     *
     * @param  list<Component>  $components
     * @return list<Select>
     */
    private function answerableSelectsIn(array $components): array
    {
        $selects = [];

        $this->walkAnswerable($components, static function (Component $component) use (&$selects): ?bool {
            if (! $component instanceof Select) {
                return null;
            }

            $selects[] = $component;

            return false;
        });

        return $selects;
    }

    /**
     * walkComponents() less every component the page hides or disables, and everything under it.
     *
     * @param  list<Component>  $components
     * @param  Closure(Component): mixed  $visit
     */
    private function walkAnswerable(array $components, Closure $visit): void
    {
        Component::walkComponents($components, static function (Component $component) use ($visit): mixed {
            if ($component->isHiddenWithoutState() || ($component instanceof Field && $component->isDisabledWithoutState()) || ($component instanceof Action && ($component->isDisabled() || $component->refusedUnderNotification() !== null))) {
                return false;
            }

            return $visit($component);
        });
    }

    /**
     * Every field that can resolve against a model (a relationship Select, CheckboxList or modal
     * table select), for the context an owning table hands down.
     *
     * @param  list<Component>  $components
     * @return list<CanSaveThroughRelationship>
     */
    private function relationshipFieldsIn(array $components): array
    {
        $fields = [];

        Component::walkComponents($components, static function (Component $component) use (&$fields): ?bool {
            if (! $component instanceof CanSaveThroughRelationship) {
                return null;
            }

            $fields[] = $component;

            return false;
        });

        return $fields;
    }

    /**
     * Injects the resource options URL into every async-search select without an explicit
     * optionsUrl. The resolver maps a field name to its route URL.
     *
     * @param  list<Component>  $components
     * @param  callable(string): string  $urlFor
     */
    private function injectAsyncOptionUrls(array $components, callable $urlFor, string $query = '', bool $override = false): void
    {
        foreach ($this->selectFieldsIn($components) as $select) {
            if ($select->hasAsyncSearch() && ($override || ! $select->hasProp('optionsUrl'))) {
                $name = $select->propValue('name');

                if (is_string($name)) {
                    $select->optionsUrl($urlFor($name).$query);
                }
            }
        }

        // An item's field is found by its path, which the reader's POST carries with the state.
        [$selects, $pickers] = $this->itemFieldsIn($components);

        foreach ($selects as [$select, $path]) {
            if ($select->hasAsyncSearch() && ($override || ! $select->hasProp('optionsUrl'))) {
                $select->postOptionsTo($urlFor($path).$query);
            }
        }

        // A picker's table is posted for wherever the page cannot hold it.
        foreach ($pickers as [$picker, $path]) {
            $picker->postTableTo($urlFor($path).$query);
        }

        $optionForm = $this->optionFormPickers($components);
        $pickers = $this->pickersIn($components);
        $named = [];

        // Those of a row select's option form are not among the pickers outside every list.
        foreach ($optionForm as $picker) {
            if (! in_array($picker, $pickers, true)) {
                $pickers[] = $picker;
            }
        }

        foreach ($pickers as $picker) {
            if (! $picker->needsItsOwnTable() && ! in_array($picker, $optionForm, true)) {
                continue;
            }

            $name = $picker->propValue('name');

            if (! is_string($name)) {
                continue;
            }

            if (isset($named[$name])) {
                throw new LogicException(sprintf('Two modal table selects named "%s" in one form ask for their tables by name, so neither could be told apart. Rename one.', $name));
            }

            $named[$name] = true;
            $picker->postTableTo($urlFor($name).$query);
        }
    }

    /**
     * Every picker outside a repeater item or builder block, the item's own being found by path.
     *
     * @param  list<Component>  $components
     * @return list<ModalTableSelect>
     */
    private function pickersIn(array $components): array
    {
        $pickers = [];

        Component::walkComponents($components, static function (Component $component) use (&$pickers): ?bool {
            if ($component instanceof Repeater || $component instanceof Builder) {
                return false;
            }

            if ($component instanceof ModalTableSelect) {
                $pickers[] = $component;
            }

            return null;
        });

        return $pickers;
    }

    /**
     * The selects and pickers of every repeater and builder item template, each with the path its
     * items' posts name. A picker in an option form inside an item is left out: the path could not
     * say which form's state it reads.
     *
     * @param  list<Component>  $components
     * @return array{list<array{Select, string}>, list<array{ModalTableSelect, string}>}
     */
    private function itemFieldsIn(array $components): array
    {
        $selects = $pickers = [];

        Component::walkComponents($components, function (Component $component) use (&$selects, &$pickers): ?bool {
            if (! $component instanceof Repeater && ! $component instanceof Builder) {
                return null;
            }

            $prefix = $component->getName().'.'.Repeater::INDEX_WILDCARD.($component instanceof Builder ? '.data' : '');
            $simple = $component instanceof Repeater && $component->isSimple();
            $pathOf = static fn (string $name): string => $simple ? $prefix : $prefix.'.'.$name;

            Component::walkComponents($component->itemTemplateComponents(), static function (Component $descendant) use (&$selects, &$pickers, $pathOf): ?bool {
                $name = $descendant instanceof Select || $descendant instanceof ModalTableSelect ? $descendant->propValue('name') : null;

                if (! is_string($name)) {
                    return null;
                }

                if ($descendant instanceof Select) {
                    $selects[] = [$descendant, $pathOf($name)];

                    return false;
                }

                $pickers[] = [$descendant, $pathOf($name)];

                return false;
            });

            return false;
        });

        return [$selects, $pickers];
    }

    /**
     * The async-search select the options route was asked for, or null: an unknown name, a
     * non-select field and a select with no async surface all miss, so the route 404s.
     *
     * @param  list<Select>  $selects
     */
    private function asyncSelectNamed(array $selects, string $name): ?Select
    {
        return array_find($selects, static fn (Select $select): bool => $select->propValue('name') === $name && $select->hasAsyncSearch());
    }

    /**
     * The select a request names: a field of these components, else, for an item path, a field of
     * that row of a repeater or builder, bound to the posted row. A leading `@` asks for a picker
     * instead of a select (see OptionsRequest). Null makes the route 404.
     *
     * @param  list<Component>  $components
     */
    private function answerableAsyncSelect(array $components, string $name): Select|ModalTableSelect|null
    {
        if (str_starts_with($name, '@')) {
            $name = substr($name, 1);

            $optionForm = $this->optionFormPickers($components);
            $found = $this->postedPickerNamed($components, $name);

            if ($found !== null && ($found->needsItsOwnTable() || in_array($found, $optionForm, true))) {
                return $found;
            }

            $inOptionForm = array_find($optionForm, static fn (ModalTableSelect $picker): bool => $picker->propValue('name') === $name);

            if ($inOptionForm !== null) {
                return $inOptionForm;
            }

            return $this->answerableInItem($components, $name, fn (array $row): ?ModalTableSelect => $this->postedPickerNamed($row, $name));
        }

        return $this->asyncSelectNamed($this->answerableSelectsIn($components), $name)
            ?? $this->answerableInItem($components, $name, fn (array $row): ?Select => $this->asyncSelectNamed($this->answerableSelectsIn($row), $name));
    }

    /**
     * @param  list<Component>  $components
     */
    private function postedPickerNamed(array $components, string $name): ?ModalTableSelect
    {
        $found = null;

        $this->walkAnswerable($components, static function (Component $component) use (&$found, $name): ?bool {
            if ($component instanceof Repeater || $component instanceof Builder) {
                return false;
            }

            if ($component instanceof ModalTableSelect && $component->propValue('name') === $name) {
                $found ??= $component;
            }

            return null;
        });

        return $found;
    }

    /**
     * @param  list<Component>  $components
     * @return list<ModalTableSelect>
     */
    private function optionFormPickers(array $components): array
    {
        $pickers = [];

        // A row's select keeps its option form too, which reads that form's state and no row's.
        foreach ([...$this->selectFieldsIn($components), ...array_column($this->itemFieldsIn($components)[0], 0)] as $select) {
            array_push($pickers, ...$this->pickersIn([$select]));
        }

        return $pickers;
    }

    /**
     * The rows come from the state the request posted and pushed, so a path is only ever a row of
     * it. A hidden or disabled list, or a field hidden or disabled in the row, answers nothing.
     *
     * @template T of Component
     *
     * @param  list<Component>  $components
     * @param  Closure(list<Component>): ?T  $find
     * @return ?T
     */
    private function answerableInItem(array $components, string $path, Closure $find): ?Component
    {
        if (preg_match('/^([^.]+)\.(\d+)(?:\..+)?$/', $path, $matches) !== 1) {
            return null;
        }

        [, $owner, $index] = $matches;
        $list = null;

        $this->walkAnswerable($components, static function (Component $component) use (&$list, $owner): mixed {
            if ($component instanceof Repeater || $component instanceof Builder) {
                $list ??= $component->getName() === $owner ? $component : null;

                return false;
            }

            return null;
        });

        $state = $list?->reactiveContext()?->state;

        if ($list === null || $state === null || ! $state->isAvailable()) {
            return null;
        }

        $rows = $state->get($owner);
        $max = $list->getMaxItems();

        if (! is_array($rows) || ! array_key_exists($index, $rows) || ($max !== null && (int) $index >= $max)) {
            return null;
        }

        return $find([$list->itemSchemaFor($index, $rows[$index])]);
    }
}
