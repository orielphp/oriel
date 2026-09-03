<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Form\Concerns;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Fields\Repeater;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\ItemRules;
use Oriel\Oriel\Schema\Support\ReactiveContext;
use WeakReference;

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
 * from the values the validator itself will validate (`FormRequest::validationData()`
 * when the request overrides it, the body otherwise) through the same
 * `FormState`/`Get` machinery a reactive round trip uses (ADR-0048 D1), never from
 * any claim the browser makes about what was visible. That is ADR-0048 D2's
 * invariant, and it is what survives that record's amendment. v5 does the same
 * thing one layer down: its schema-level `getValidationRules()` skips a hidden
 * component outright.
 *
 * A value the form does not let the reader WRITE is not let to DECIDE either: a
 * disabled or `dehydrated(false)` field's posted value is replaced by the field's
 * own literal default before any condition reads it, the same trust line ADR-0068
 * draws for what a save may persist.
 *
 * ITEM FIELDS ARE COMPILED PER ROW under the owner's WILDCARD key (`lines.*`)
 * through Laravel's own `CompilableRules` seam (`ItemRules`, the linear form of
 * `Rule::forEach`), so the author-facing key is the one a FormRequest can name and
 * override at authoring time, while the validator expands it against the submitted
 * rows and reports each failure under the row's concrete key (`lines.2.hours`). A
 * per-row condition (`visible(fn (Get $get) => $get('kind') === 'hours')`) is
 * therefore answered per row, which one wildcard rule could never express. Rows
 * beyond a declared `maxItems()` compile to nothing and the owner's own `max:`
 * reports them. v5 registers one child schema per item and reaches the same
 * concrete keys; the divergence, recorded in ADR-0073, is that v5 keys items by
 * UUID where Oriel's wire keys them by index (ADR-0043).
 *
 * THE FORM IS CONSUMED. Pushing the posted body as state writes it into the
 * fields' defaults, so a form that has answered a validation call refuses to
 * serialize afterwards rather than paint a reader's values as the author's.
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
     * Keyed `{name}.{rule}` for Laravel, `{name}.*.{rule}` for an item field, which
     * the validator resolves back from the row's concrete key.
     *
     * @return array<string, string>
     */
    public function getValidationMessages(Request $request): array
    {
        $this->prepareValidationState($request);

        return $this->validationMeta()['messages'];
    }

    /** Whether a validation call has pushed a request's body into this form. */
    public function isConsumedByValidation(): bool
    {
        return $this->consumedByValidation;
    }

    /**
     * Seeds and pushes the request's data as the form's state, once per request
     * OBJECT (held weakly, so a recycled object id cannot answer a later request
     * with an earlier one's body), so every condition, `required()` Closure and
     * rule resolver below reads the values the validator will validate. This is
     * prepareReactiveContext()'s body without its gate: a form needs no
     * `reactive()` endpoint to be VALIDATED against its own state, because
     * validation is not serialization and nothing here reaches the wire.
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

        // Read BEFORE the push: pushState() fills the posted values into the
        // fields' defaults, so a default read afterwards would be the very value
        // the trust line below exists to replace.
        $defaults = $this->literalDefaults();

        $this->pushState(FormState::make($data));

        $untrusted = $this->untrustedValues($data, $defaults);

        if ($untrusted === []) {
            return;
        }

        foreach ($untrusted as $path => $default) {
            Arr::set($data, $path, $default);
        }

        $this->applyReactiveContext(ReactiveContext::make(FormState::make($data), $this->operation, fn (string $path): ?Field => $this->fieldAt($path)));

        // The row clones built for the scan above carry the UNSANITISED context
        // (a clone copies its template's context at clone time and is not in the
        // tree the push above walks), so they are rebuilt from the re-contexted
        // template when the compile asks for them.
        $this->validationRows = [];
    }

    /**
     * The fields whose values a submit of THIS form carries: every Field reached
     * through the containers' children and slots, with a Field itself a leaf. A
     * Field's own slots are detached schemas (a select's `createOptionForm()` and
     * `editOptionForm()` post to the option route, never with this form), so they
     * are not walked, which is also why the reactive seed walk, which does descend
     * into them, is the wrong walk for anything that speaks about this form's body.
     *
     * @param  list<Component>  $components
     * @return list<Field>
     */
    private function formFields(array $components): array
    {
        $fields = [];

        foreach ($components as $component) {
            if ($component instanceof Field) {
                $fields[] = $component;

                continue;
            }

            foreach ($this->formFields([...$component->componentChildren(), ...$component->slotComponents()]) as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Every field's literal default, keyed by name, and every item field's by its
     * WILDCARD path (`lines.*.kind`), read off the unbound template before any
     * posted value is filled in. A Closure default contributes null, as it does
     * to the reactive seed.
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
     * The posted paths whose values the form does not let the reader write, each
     * with the literal default that replaces it: a disabled field, a
     * `dehydrated(false)` field, and the same two inside every submitted row.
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

            if ($component->isDisabled() || ! $component->isDehydrated()) {
                $untrusted[$name] = $defaults[$name] ?? null;

                continue;
            }

            if (! $component instanceof OwnsSubtreeState) {
                continue;
            }

            $rows = $data[$name] ?? [];
            $max = $component->propValue('maxItems');

            foreach (is_array($rows) ? $rows : [] as $index => $row) {
                // The same cap the compile honours: a row past maxItems() is never
                // compiled, so nothing it says can decide anything either.
                if (is_int($max) && (int) $index >= $max) {
                    break;
                }

                foreach ($this->rowSchema($component, $name, (string) $index, $row)->subtreeComponents() as $descendant) {
                    if (! $descendant instanceof Field || ! ($descendant->isDisabled() || ! $descendant->isDehydrated())) {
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

    private static function literalDefault(Field $field): mixed
    {
        $default = $field->propValue('default');

        return $default instanceof Closure ? null : $default;
    }

    /**
     * One clone of an owner's item schema bound to one submitted row, built once
     * per request and shared by the trust scan and the per-row compile.
     */
    private function rowSchema(OwnsSubtreeState&Field $owner, string $name, string $index, mixed $row): Component
    {
        return $this->validationRows[$name][$index] ??= $owner->itemSchemaFor($index, $row);
    }

    /**
     * Two fields answering to one name would collapse to the last one's rules
     * with nothing said, the same way two layout columns sharing a key did before
     * ADR-0034 refused them. Item template names live in their own namespace
     * (`kind` inside `lines` never collides with a top-level `kind`), which is
     * what the seed walk already knows.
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
     * @param  array<string, mixed>  $rules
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

            if ($component instanceof OwnsSubtreeState) {
                $max = $component->propValue('maxItems');

                $rules[$name.'.*'] = new ItemRules(
                    fn (mixed $row, string $attribute): array => $this->itemRulesFor($component, $name, $row, $attribute, is_int($max) ? $max : null),
                );

                continue;
            }

            $nested = $component->getNestedRecursiveValidationRules();

            if ($nested !== []) {
                $rules[$name.'.*'] = $nested;
            }
        }
    }

    /**
     * The rules for ONE submitted row, keyed relative to the row (`hours`, or
     * `data.text` for a builder block), or a plain list when the row IS the value
     * (a simple repeater). Laravel calls this once per element of the posted
     * array at validator construction and prefixes each key with the element's
     * concrete path. A row past the owner's `maxItems()` compiles to nothing: the
     * owner's own `max:` rule is what reports it, and not compiling it is what
     * keeps a flood of forged rows from buying a flood of work.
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
     * Row independent, so the item TEMPLATE is walked once under its wildcard
     * names (`lines.*.hours`): Laravel resolves a concrete failing key back to
     * the wildcard it was exploded from when it looks up attributes and messages.
     * Built once per request, since the validator asks for both maps.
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
