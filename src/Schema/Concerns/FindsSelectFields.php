<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Builder;
use Oriel\Oriel\Schema\Components\Fields\Field;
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

        // An item's select is found by its path, which the reader's POST carries with the state.
        foreach ($this->itemSelectsIn($components) as [$select, $path]) {
            if ($select->hasAsyncSearch() && ($override || ! $select->hasProp('optionsUrl'))) {
                $select->postOptionsTo($urlFor($path).$query);
            }
        }
    }

    /**
     * The selects of every repeater and builder item template, each with the path its items' posts name.
     *
     * @param  list<Component>  $components
     * @return list<array{Select, string}>
     */
    private function itemSelectsIn(array $components): array
    {
        $found = [];

        Component::walkComponents($components, function (Component $component) use (&$found): ?bool {
            if (! $component instanceof Repeater && ! $component instanceof Builder) {
                return null;
            }

            $prefix = $component->getName().'.'.Repeater::INDEX_WILDCARD.($component instanceof Builder ? '.data' : '');
            $simple = $component instanceof Repeater && $component->isSimple();

            Component::walkComponents($component->itemTemplateComponents(), static function (Component $descendant) use (&$found, $prefix, $simple): void {
                if ($descendant instanceof Select && is_string($name = $descendant->propValue('name'))) {
                    $found[] = [$descendant, $simple ? $prefix : $prefix.'.'.$name];
                }
            });

            return false;
        });

        return $found;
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
     * that row of a repeater or builder, bound to the posted row. Null makes the route 404.
     *
     * @param  list<Component>  $components
     */
    private function answerableAsyncSelect(array $components, string $name): ?Select
    {
        return $this->asyncSelectNamed($this->answerableSelectsIn($components), $name) ?? $this->asyncItemSelect($components, $name);
    }

    /**
     * The rows come from the state the request posted and pushed, so a path is only ever a row of
     * it. A hidden or disabled list, or a field hidden or disabled in the row, answers nothing.
     *
     * @param  list<Component>  $components
     */
    private function asyncItemSelect(array $components, string $path): ?Select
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

        return $this->asyncSelectNamed($this->answerableSelectsIn([$list->itemSchemaFor($index, $rows[$index])]), $path);
    }
}
