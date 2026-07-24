<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Select;

/**
 * The shared select-field walker behind the ADR-0031 async options plumbing.
 * A Form walks its schema and a Table walks its action schemas to hand
 * relationship selects their model context, inject the resource options URL
 * into async-searchable fields, and find the field the options route was
 * asked for. The traversal rides the ADR-0029 internal accessors
 * (componentChildren/slotComponents), so nothing public widens on Component.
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

        foreach ($components as $component) {
            if ($component instanceof Select) {
                $selects[] = $component;

                continue;
            }

            $selects = [
                ...$selects,
                ...$this->selectFieldsIn($component->componentChildren()),
                ...$this->selectFieldsIn($component->slotComponents()),
            ];
        }

        return $selects;
    }

    /**
     * Injects the resource options URL (ADR-0031 D2) into every async-search
     * select that has no explicit optionsUrl of its own. The resolver maps a
     * field name to its route URL.
     *
     * @param  list<Select>  $selects
     * @param  callable(string): string  $urlFor
     */
    private function injectAsyncOptionUrls(array $selects, callable $urlFor): void
    {
        foreach ($selects as $select) {
            if ($select->hasAsyncSearch() && ! $select->hasProp('optionsUrl')) {
                $name = $select->propValue('name');

                if (is_string($name)) {
                    $select->optionsUrl($urlFor($name));
                }
            }
        }
    }

    /**
     * The async-search select the options route was asked for, or null: an
     * unknown name, a non-select field, and a select with no async surface
     * all miss, so the route 404s (ADR-0031 D2).
     *
     * @param  list<Select>  $selects
     */
    private function asyncSelectNamed(array $selects, string $name): ?Select
    {
        foreach ($selects as $select) {
            if ($select->propValue('name') === $name && $select->hasAsyncSearch()) {
                return $select;
            }
        }

        return null;
    }
}
