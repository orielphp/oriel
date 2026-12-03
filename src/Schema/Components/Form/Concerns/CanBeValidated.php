<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Form\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ItemRules;
use Oriel\Oriel\Schema\Support\NumberCast;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use WeakReference;

/**
 * The rules, attributes and messages a form derives from its schema, under v5's names, for the
 * application's FormRequest to compose (ComposesSchemaValidation is the request half). The
 * request spreads them under its own, so its keys win.
 *
 * Visibility is judged by the server from the values the validator will validate, through the same
 * FormState/Get machinery as a reactive round trip, never from the browser's claim. A hidden field
 * derives `exclude`, so a 422 never lands on a field with nothing on screen. A field that does not
 * write (disabled, or dehydrated(false)) derives `exclude` too, and its posted value is replaced by
 * the record's value, or its literal default without one, before any condition reads it.
 *
 * Item fields compile per row under the owner's wildcard key (`lines.*`) through Laravel's
 * CompilableRules seam, so a per-row condition is answered per row and failures report at
 * `lines.2.hours`. Rows past maxItems() compile to nothing; the owner's `max:` reports them. The
 * wire keys items by index.
 *
 * A form that answered a validation call refuses to serialize afterwards, since its defaults now
 * hold the reader's values.
 */
trait CanBeValidated
{
    /** @var WeakReference<Request>|null */
    private ?WeakReference $validationRequest = null;

    /** @var array{attributes: array<string, string>, messages: array<string, string>}|null */
    private ?array $validationMeta = null;

    /** @var array<string, array<int|string, Component>> item clones per owner, per row index, shared by the trust scan and the compile */
    private array $validationRows = [];

    private bool $consumedByValidation = false;

    /**
     * @return array<string, mixed>
     */
    public function getValidationRules(Request $request): array
    {
        $this->prepareValidationState($request);

        $rules = [];

        $this->collectRules([...$this->componentChildren(), ...$this->slotComponents()], false, $rules);

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function getValidationAttributes(Request $request): array
    {
        $this->prepareValidationState($request);

        return $this->validationMeta()['attributes'];
    }

    /**
     * `{name}.{rule}`, or `{name}.*.{rule}` for an item field.
     *
     * @return array<string, string>
     */
    public function getValidationMessages(Request $request): array
    {
        $this->prepareValidationState($request);

        return $this->validationMeta()['messages'];
    }

    /**
     * Validated data with each numeric field's posted string converted as PHP converts a numeric
     * string (`"42"` is `42`, `"1e2"` is `100.0`). Rows are judged by their own item schema, so a
     * Builder block's field decides for its block alone. Anything that is not a numeric string is
     * left as posted.
     *
     * @param  array<array-key, mixed>  $validated
     * @return array<array-key, mixed>
     */
    public function castNumericState(array $validated): array
    {
        return $this->castNumericIn([...$this->componentChildren(), ...$this->slotComponents()], $validated);
    }

    /**
     * The posted state less every path the reader may not write: a hidden field, one under a
     * hidden container, one that is not dehydrated, and the same inside each row, judged from the
     * posted values as validation judges them. For the non-navigating save, which hands the
     * application what was posted.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function withoutUnwritablePaths(Request $request, array $state, bool $keepUndehydrated = false): array
    {
        $this->prepareValidationState($request);

        foreach ($this->unwritablePaths([...$this->componentChildren(), ...$this->slotComponents()], false, $request->all(), $keepUndehydrated) as $path) {
            // Arr::forget() stops at a flat key, which would leave a nested copy posted beside it.
            unset($state[$path]);
            Arr::forget($state, $path);
        }

        return $state;
    }

    /**
     * The state a call on the page's call route evaluates this form with (ADR-0172): the posted
     * state less every path the reader may not write (a hidden or disabled field, one under a
     * hidden container), each such top-level path reading the record's value, else the field's
     * seed, as v5 keeps a disabled field's state on the server. An enabled field that is only not
     * dehydrated keeps what the reader typed, as v5's Livewire state does; a save still drops it. Pushed, so `$get`, visibility and disabled
     * state read it. The form answers no render afterwards.
     *
     * @internal
     *
     * @param  array<string, mixed>  $posted
     */
    public function callState(array $posted): FormState
    {
        $seed = $this->seedState();
        $state = FormState::make($this->withoutUnwritablePaths(Request::create('/', 'POST', $posted), $posted, keepUndehydrated: true));
        $attributes = $this->record instanceof Model ? $this->record->attributesToArray() : $this->record ?? [];

        // The record's value where it has one, dotted names included, as prepareValidationState() trusts it.
        foreach ($seed as $path => $default) {
            $seed[$path] = data_get($attributes, $path) ?? $default;
        }

        $state->fillAbsent($seed);

        $this->pushState($state);

        return $state;
    }

    /**
     * v5's `getItemState()` for the call route: the item at $key of the field named $name,
     * validated alone with the rules this form composes for its rows (the owner's own rules, which
     * judge the whole list, left out), numbers cast. Throws with the item's own error paths.
     *
     * @internal
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validatedItemState(string $name, string $key, FormState $state): array
    {
        $request = Request::create('/', 'POST', $state->all());
        $rules = array_filter($this->getValidationRules($request), static fn (string $rule): bool => str_starts_with($rule, $name.'.'), ARRAY_FILTER_USE_KEY);
        $data = [];
        $rows = $state->get($name);
        Arr::set($data, $name, [$key => is_array($rows) ? ($rows[$key] ?? null) : null]);

        $validated = $this->castNumericState(Validator::make($data, $rules, $this->getValidationMessages($request), $this->getValidationAttributes($request))->validate());
        $item = Arr::get($validated, $name.'.'.$key);

        return is_array($item) ? $item : [];
    }

    public function isConsumedByValidation(): bool
    {
        return $this->consumedByValidation;
    }

    /**
     * Once per request object (held weakly, so a recycled id cannot answer with another request's
     * body), so every condition and rule resolver reads what the validator will validate. No
     * reactive() endpoint is needed: nothing here reaches the wire.
     */
    private function prepareValidationState(Request $request): void
    {
        if ($this->validationRequest?->get() === $request) {
            return;
        }

        $this->validationRequest = WeakReference::create($request);
        $this->validationMeta = null;
        $this->validationRows = [];
        $this->consumedByValidation = true;

        $this->assertUniqueFieldNames();

        $data = $request instanceof FormRequest ? $request->validationData() : $request->all();

        // Read before pushState(), which fills the posted values into the defaults.
        $defaults = $this->literalDefaults();

        $this->pushState(FormState::make($data));

        $untrusted = $this->untrustedValues($data, $defaults);

        if ($untrusted === []) {
            return;
        }

        // On an edit the reader was shown the record's value, as v5 keeps a disabled field's state
        // on the server; a new record has only the default.
        $attributes = $this->record instanceof Model ? $this->record->attributesToArray() : $this->record ?? [];

        foreach ($untrusted as $path => $default) {
            Arr::set($data, $path, data_get($attributes, $path) ?? $default);
        }

        $this->applyReactiveContext(ReactiveContext::make(FormState::make($data), $this->operation, fn (string $path): ?Field => $this->fieldAt($path), $this->record, $this->modelClass));

        // Row clones copy their template's context at clone time, so they are rebuilt from the
        // re-contexted template.
        $this->validationRows = [];
    }

    /**
     * The fields a submit of this form carries. A field's own slots (option forms) post elsewhere
     * and are not walked.
     *
     * @param  list<Component>  $components
     * @return list<Field>
     */
    private function formFields(array $components): array
    {
        $fields = [];

        Component::walkComponents($components, static function (Component $component) use (&$fields): void {
            if ($component instanceof Field) {
                $fields[] = $component;
            }
        }, Component::STOP_AT_ACTION | Component::STATE_SLOTS_ONLY);

        return $fields;
    }

    /**
     * Keyed by name, and item fields by wildcard path (`lines.*.kind`), read before any posted
     * value is filled in. A closure default contributes null.
     *
     * @return array<string, mixed>
     */
    private function literalDefaults(): array
    {
        $defaults = [];

        foreach ($this->formFields([...$this->componentChildren(), ...$this->slotComponents()]) as $component) {
            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            $defaults[$name] = self::literalDefault($component);

            if (! $component instanceof OwnsSubtreeState) {
                continue;
            }

            foreach ($component->itemSchemaFor(Repeater::INDEX_WILDCARD, [])->subtreeComponents() as $descendant) {
                $path = $descendant instanceof Field ? $descendant->propValue('name') : null;

                if (is_string($path) && $path !== '') {
                    $defaults[$path] = self::literalDefault($descendant);
                }
            }
        }

        return $defaults;
    }

    /**
     * Posted paths the reader may not write (not dehydrated, in rows too), each with its replacing
     * default.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function untrustedValues(array $data, array $defaults): array
    {
        $untrusted = [];

        foreach ($this->formFields([...$this->componentChildren(), ...$this->slotComponents()]) as $component) {
            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            if (! $component->isDehydrated()) {
                $untrusted[$name] = $defaults[$name] ?? null;

                continue;
            }

            if (! $component instanceof OwnsSubtreeState) {
                continue;
            }

            $rows = $data[$name] ?? [];
            $max = $component->getMaxItems();

            foreach (is_array($rows) ? $rows : [] as $index => $row) {
                // A row past maxItems() is never compiled, so it decides nothing.
                if ($max !== null && (int) $index >= $max) {
                    break;
                }

                foreach ($this->rowSchema($component, $name, (string) $index, $row)->subtreeComponents() as $descendant) {
                    if (! $descendant instanceof Field || $descendant->isDehydrated()) {
                        continue;
                    }

                    $path = $descendant->propValue('name');

                    if (is_string($path) && $path !== '') {
                        $untrusted[$path] = $defaults[(string) preg_replace('/^'.preg_quote($name, '/').'\.\d+\./', $name.'.'.Repeater::INDEX_WILDCARD.'.', $path)] ?? null;
                    }
                }
            }
        }

        return $untrusted;
    }

    /**
     * @param  list<Component>  $components
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function castNumericIn(array $components, array $data): array
    {
        foreach ($this->formFields($components) as $field) {
            $name = $field->propValue('name');

            if (! is_string($name) || $name === '' || ! Arr::has($data, $name)) {
                continue;
            }

            if ($field->castsStateToNumber()) {
                Arr::set($data, $name, NumberCast::cast(Arr::get($data, $name), $field->castsStateToInteger()));

                continue;
            }

            if (! $field instanceof OwnsSubtreeState) {
                continue;
            }

            $rows = Arr::get($data, $name);

            foreach (is_array($rows) ? $rows : [] as $index => $row) {
                $data = $this->castNumericIn([$this->rowSchema($field, $name, (string) $index, $row)], $data);
            }
        }

        return $data;
    }

    /** A range slider's value is a list, so its members are cast one by one. */
    private static function literalDefault(Field $field): mixed
    {
        $default = $field->propValue('default');

        return $default instanceof Closure ? null : $default;
    }

    /** Built once per request, shared by the trust scan and the compile. */
    private function rowSchema(OwnsSubtreeState&Field $owner, string $name, string $index, mixed $row): Component
    {
        return $this->validationRows[$name][$index] ??= $owner->itemSchemaFor($index, $row);
    }

    /**
     * Two fields with one name would silently collapse to the last one's rules. Item template
     * names are their own namespace.
     */
    private function assertUniqueFieldNames(): void
    {
        $seen = [];

        foreach ($this->formFields([...$this->componentChildren(), ...$this->slotComponents()]) as $component) {
            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            if (isset($seen[$name])) {
                throw new LogicException(sprintf('Two fields in this form are named "%s". A rule set, an error and a posted value can each belong to only one of them, so give each field its own name.', $name));
            }

            $seen[$name] = true;
        }
    }

    /**
     * @param  list<Component>  $components
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private function unwritablePaths(array $components, bool $concealed, array $data, bool $keepUndehydrated = false): array
    {
        $paths = [];

        foreach ($components as $component) {
            $hidden = $concealed || ! $component->isVisible();

            if ($component instanceof Action) {
                continue;
            }

            if (! $component instanceof Field) {
                $paths = [...$paths, ...$this->unwritablePaths([...$component->componentChildren(), ...$component->slotComponents()], $hidden, $data, $keepUndehydrated)];

                continue;
            }

            $paths = [...$paths, ...$this->unwritablePaths($component->stateSlotComponents(), $hidden, $data, $keepUndehydrated)];

            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            if ($hidden || ($keepUndehydrated ? $component->isDisabled() : ! $component->isDehydrated())) {
                $paths[] = $name;

                continue;
            }

            if (! $component instanceof OwnsSubtreeState) {
                continue;
            }

            $rows = Arr::get($data, $name);

            foreach (is_array($rows) ? $rows : [] as $index => $row) {
                $paths = [...$paths, ...$this->unwritablePaths([$this->rowSchema($component, $name, (string) $index, $row)], false, $data, $keepUndehydrated)];
            }
        }

        return $paths;
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, mixed>  $rules
     */
    private function collectRules(array $components, bool $concealed, array &$rules): void
    {
        foreach ($components as $component) {
            $hidden = $concealed || ! $component->isVisible();

            if ($component instanceof Action) {
                continue;
            }

            if (! $component instanceof Field) {
                $this->collectRules([...$component->componentChildren(), ...$component->slotComponents()], $hidden, $rules);

                continue;
            }

            $this->collectFieldRules($component, $hidden, $rules);

            // The slot fields are the form's own state, hidden with their owner.
            $this->collectRules($component->stateSlotComponents(), $hidden, $rules);
        }
    }

    /**
     * @param  array<string, mixed>  $rules
     */
    private function collectFieldRules(Field $component, bool $hidden, array &$rules): void
    {
        $name = $component->propValue('name');

        if (! is_string($name) || $name === '') {
            return;
        }

        // Hidden, under a hidden container, or not dehydrated: the key is excluded.
        if ($hidden || ! $component->isDehydrated()) {
            $rules[$name] = ['exclude'];

            return;
        }

        $rules[$name] = $component->getValidationRules();

        if ($component instanceof OwnsSubtreeState) {
            $max = $component->getMaxItems();

            $rules[$name.'.*'] = new ItemRules(
                fn (mixed $row, string $attribute): array => $this->itemRulesFor($component, $name, $row, $attribute, $max),
            );

            return;
        }

        $nested = $component->getNestedRecursiveValidationRules();

        if ($nested !== []) {
            $rules[$name.'.*'] = $nested;
        }
    }

    /**
     * Rules for one submitted row, keyed relative to it (`hours`, `data.text`), or a plain list
     * when the row is the value. Laravel calls this per element and prefixes the concrete path. A
     * row past maxItems() compiles to nothing, so forged rows buy no work.
     *
     * @return array<string, array<int, mixed>>|array<int, mixed>
     */
    private function itemRulesFor(OwnsSubtreeState&Field $owner, string $name, mixed $row, string $attribute, ?int $maxItems): array
    {
        $index = Str::afterLast($attribute, '.');

        if ($maxItems !== null && (int) $index >= $maxItems) {
            return [];
        }

        $prefix = $name.'.'.$index.'.';
        $item = $this->rowSchema($owner, $name, $index, $row);

        $absolute = [];

        $this->collectRules([$item], false, $absolute);

        if (array_key_exists($name.'.'.$index, $absolute)) {
            $element = $absolute[$name.'.'.$index];

            return is_array($element) ? $element : [];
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
     * Row-independent, so the template is walked once under wildcard names; Laravel maps a
     * concrete failing key back to its wildcard.
     *
     * @return array{attributes: array<string, string>, messages: array<string, string>}
     */
    private function validationMeta(): array
    {
        if ($this->validationMeta !== null) {
            return $this->validationMeta;
        }

        $attributes = [];
        $messages = [];

        $this->collectAttributesAndMessages([...$this->componentChildren(), ...$this->slotComponents()], $attributes, $messages);

        return $this->validationMeta = ['attributes' => $attributes, 'messages' => $messages];
    }

    /**
     * @param  list<Component>  $components
     * @param  array<string, string>  $attributes
     * @param  array<string, string>  $messages
     */
    private function collectAttributesAndMessages(array $components, array &$attributes, array &$messages): void
    {
        Component::walkComponents($components, function (Component $component) use (&$attributes, &$messages): void {
            $name = $component instanceof Field ? $component->propValue('name') : null;

            if (! $component instanceof Field || ! is_string($name) || $name === '') {
                return;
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
        }, Component::STOP_AT_ACTION | Component::STATE_SLOTS_ONLY);
    }
}
