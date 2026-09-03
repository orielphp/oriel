<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Form\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Support\FormState;

/**
 * The rules, attributes and messages a form DERIVES from its schema, under
 * Filament v5's names (`Filament\Schemas\Concerns\CanBeValidated`), for the
 * application's FormRequest to compose (ADR-0073).
 *
 * THE FORMREQUEST IS THE AUTHORITY, UNCHANGED (ADR-0005). This trait validates
 * nothing. It hands the request three maps the request spreads UNDER its own, so
 * a key the request declares itself replaces the derived one, and where the two
 * disagree the request wins. `Oriel\Oriel\Http\Concerns\ComposesSchemaValidation`
 * is the request-side half of that contract.
 *
 * EACH TAKES THE REQUEST because the posted values are what the walk evaluates
 * visibility against. A field a condition has hidden derives `exclude`, so its
 * key is dropped from the validated data and none of its rules run, which is what
 * keeps `docs/05-forms/07-validation.md`'s contract ("a form may never hide a
 * validation failure") when `required()` is a rule: a 422 can never land on a
 * field with nothing on screen to draw it. The verdict is the SERVER'S, computed
 * from the posted values through the same `FormState`/`Get` machinery a reactive
 * round trip uses (ADR-0048 D1), never from any claim the browser makes about
 * what was visible. That is ADR-0048 D2's invariant, and it is what survives that
 * record's amendment. v5 does the same thing one layer down: its schema-level
 * `getValidationRules()` skips a hidden component outright.
 *
 * ITEM FIELDS ARE COMPILED PER ROW under the owner's WILDCARD key
 * (`lines.*`), through Laravel's own `Rule::forEach`, so the author-facing key is
 * the one a FormRequest can name and override at authoring time, while the
 * validator expands it against the submitted rows and reports each failure under
 * the row's concrete key (`lines.2.hours`). A per-row condition
 * (`visible(fn (Get $get) => $get('kind') === 'hours')`) is therefore answered per
 * row, which one wildcard rule could never express. v5 registers one child schema
 * per item and reaches the same concrete keys; the divergence, recorded in
 * ADR-0073, is that v5 keys items by UUID where Oriel's wire keys them by index
 * (ADR-0043).
 *
 * Measured before it was elected (ADR-0073): the whole pass costs 38 to 170
 * microseconds on the playground's real forms, against 240 to 1500 Laravel
 * already spends validating the same bodies.
 */
trait CanBeValidated
{
    private ?int $preparedValidationRequest = null;

    /**
     * @return array<string, array<int, mixed>|NestedRules>
     */
    public function getValidationRules(Request $request): array
    {
        $this->prepareForValidation($request);

        $rules = [];

        $this->collectRules([...$this->componentChildren(), ...$this->slotComponents()], false, $rules);

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function getValidationAttributes(Request $request): array
    {
        $this->prepareForValidation($request);

        $attributes = [];
        $messages = [];

        $this->collectAttributesAndMessages([...$this->componentChildren(), ...$this->slotComponents()], $attributes, $messages);

        return $attributes;
    }

    /**
     * Keyed `{name}.{rule}` for Laravel, `{name}.*.{rule}` for an item field, which
     * the validator resolves back from the row's concrete key.
     *
     * @return array<string, string>
     */
    public function getValidationMessages(Request $request): array
    {
        $this->prepareForValidation($request);

        $attributes = [];
        $messages = [];

        $this->collectAttributesAndMessages([...$this->componentChildren(), ...$this->slotComponents()], $attributes, $messages);

        return $messages;
    }

    /**
     * Seeds and pushes the request's posted body as the form's state, once per
     * request object, so every condition, `required()` Closure and rule resolver
     * below reads the values the reader actually submitted. This is
     * prepareReactiveContext()'s body without its gate: a form needs no
     * `reactive()` endpoint to be VALIDATED against its own state, because
     * validation is not serialization and nothing here reaches the wire.
     */
    private function prepareForValidation(Request $request): void
    {
        $id = spl_object_id($request);

        if ($this->preparedValidationRequest === $id) {
            return;
        }

        $this->preparedValidationRequest = $id;

        $this->pushState(FormState::make($request->all()));
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, array<int, mixed>|NestedRules>  $rules
     */
    private function collectRules(array $components, bool $concealed, array &$rules): void
    {
        foreach ($components as $component) {
            $hidden = $concealed || ! $component->isVisible();

            if (! $component instanceof Field) {
                $this->collectRules([...$component->componentChildren(), ...$component->slotComponents()], $hidden, $rules);

                continue;
            }

            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            // A hidden field, a field beneath a hidden container, and a field the
            // author marked dehydrated(false) all derive the same thing: the key is
            // excluded, so nothing on it runs and nothing of it reaches validated().
            if ($hidden || ! $component->isDehydrated()) {
                $rules[$name] = ['exclude'];

                continue;
            }

            $rules[$name] = $component->getValidationRules();

            $nested = $component->getNestedRecursiveValidationRules();

            if ($nested !== []) {
                $rules[$name.'.*'] = $nested;
            }

            if ($component instanceof OwnsSubtreeState) {
                $rules[$name.'.*'] = Rule::forEach(
                    fn (mixed $row, string $attribute): array => $this->itemRulesFor($component, $name, $row, $attribute),
                );
            }
        }
    }

    /**
     * The rules for ONE submitted row, keyed relative to the row (`hours`, or
     * `data.text` for a builder block), or a plain list when the row IS the value
     * (a simple repeater). Laravel calls this once per element of the posted
     * array at validator construction, and prefixes each key with the element's
     * concrete path.
     *
     * @return array<string, array<int, mixed>>|array<int, mixed>
     */
    private function itemRulesFor(OwnsSubtreeState&Field $owner, string $name, mixed $row, string $attribute): array
    {
        $index = Str::afterLast($attribute, '.');
        $prefix = $name.'.'.$index.'.';
        $item = $owner->itemSchemaFor($index, $row);

        $absolute = [];

        $this->collectRules([$item], false, $absolute);

        if (array_key_exists($name.'.'.$index, $absolute)) {
            $element = $absolute[$name.'.'.$index];

            return $element instanceof NestedRules ? [] : $element;
        }

        $relative = $owner->itemRules();

        foreach ($absolute as $key => $list) {
            if (str_starts_with($key, $prefix)) {
                $relative[substr($key, strlen($prefix))] = $list;
            }
        }

        return $relative;
    }

    /**
     * Row independent, so the item TEMPLATE is walked once under its wildcard
     * names (`lines.*.hours`): Laravel resolves a concrete failing key back to
     * the wildcard it was exploded from when it looks up attributes and messages.
     *
     * @param  list<Component>  $components
     * @param  array<string, string>  $attributes
     * @param  array<string, string>  $messages
     */
    private function collectAttributesAndMessages(array $components, array &$attributes, array &$messages): void
    {
        foreach ($components as $component) {
            if (! $component instanceof Field) {
                $this->collectAttributesAndMessages([...$component->componentChildren(), ...$component->slotComponents()], $attributes, $messages);

                continue;
            }

            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            $attribute = $component->getValidationAttribute();

            if ($attribute !== null) {
                $attributes[$name] = $attribute;
            }

            foreach ($component->getValidationMessages() as $rule => $message) {
                $messages[$name.'.'.$rule] = $message;
            }

            if ($component instanceof OwnsSubtreeState) {
                $this->collectAttributesAndMessages([$component->itemSchemaFor(Repeater::INDEX_WILDCARD, [])], $attributes, $messages);
            }
        }
    }
}
