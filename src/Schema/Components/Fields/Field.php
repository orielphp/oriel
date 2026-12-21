<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\HasExtraContent;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\DerivedLabel;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\NumberCast;
use TypeError;

/**
 * Props every field carries. The name ties the form value, the FormRequest rule key and the
 * error-bag key together.
 */
abstract class Field extends Component
{
    use CanReceiveExtraAttributes;
    use Concerns\CanBeAutofocused;
    use Concerns\CanBeValidated;
    use Concerns\HasErrorMessageContent;
    use Concerns\HasHint;
    use HasExtraContent;
    use HasInlineLabel;
    use HasLabel;

    /**
     * Appended to, never replaced, as in v5.
     *
     * @var list<Closure>
     */
    private array $afterStateUpdated = [];

    /** @var array<string, mixed> */
    private array $oldState = [];

    private ?string $authoredName = null;

    private bool $shouldTranslateLabel = false;

    /** A nameless field fails fast: the name is the state path. */
    #[\Override]
    public static function make(?string $name = null): static
    {
        if ($name === null || $name === '') {
            throw new InvalidArgumentException('A field requires a non-empty name.');
        }

        $field = static::instantiate();
        $field->name($name);
        $field->configure();

        return $field;
    }

    #[\Override]
    protected function drawsInlineLabel(): bool
    {
        return true;
    }

    /** v5's translateLabel(): the set or derived label goes through __(). */
    public function translateLabel(bool $shouldTranslateLabel = true): static
    {
        $this->shouldTranslateLabel = $shouldTranslateLabel;

        return $this;
    }

    /**
     * v5's getLabel(): the set label, else getDefaultLabel()'s derivation from the last segment of
     * the name, both through __() under translateLabel(). Null for a field that draws no label.
     */
    public function getLabel(): ?string
    {
        $label = $this->evaluate($this->propValue('label'));
        $name = $this->fieldName();

        if (! is_string($label) || $label === '') {
            $label = $this->derivesLabel() && $name !== null ? DerivedLabel::fromName($name) : null;
        }

        return $label !== null && $this->shouldTranslateLabel ? (string) __($label) : $label;
    }

    protected function derivesLabel(): bool
    {
        return true;
    }

    public function name(string $name): static
    {
        // Oriel's own request keys share the body with the fields.
        if (preg_match('/^_oriel_/', $name) === 1) {
            throw new InvalidArgumentException(sprintf('The field name "%s" starts with _oriel_, a prefix Oriel reserves for its own request keys, so its value would be read as one of them. Rename the field.', $name));
        }

        return $this->prop('name', $name);
    }

    /** Always from the authored name, so a second placement renames rather than stacks. */
    public function nameUnder(string $prefix): static
    {
        $name = $this->propValue('name');
        $this->authoredName ??= is_string($name) ? $name : '';

        return $this->name($prefix.'.'.$this->authoredName);
    }

    public function helperText(string|Closure $helperText): static
    {
        return $this->prop('helperText', $helperText);
    }

    /**
     * RAW attributes on the field's wrapper, the one shared field frame, so this reaches every
     * field type. extraInputAttributes() targets each control's own markup, and only the field
     * types v5 gives it expose it.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraFieldWrapperAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('fieldWrapper', $attributes, $merge);
    }

    public function disabled(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('disabled', $condition, false);
    }

    /**
     * For the save boundary, which must refuse a field the form does not offer. A closure resolves
     * through the ordinary bag.
     */
    public function isDisabled(): bool
    {
        return (bool) $this->evaluate($this->propValue('disabled')) || $this->isDisabledByContainer();
    }

    #[\Override]
    protected function declaredDisabled(): bool|Closure|null
    {
        $disabled = $this->propValue('disabled');

        return is_bool($disabled) || $disabled instanceof Closure ? $disabled : null;
    }

    /**
     * Disabled by a literal or a closure that reads no form state, as isHiddenWithoutState() reads
     * hidden.
     *
     * @internal
     */
    public function isDisabledWithoutState(): bool
    {
        if ($this->isDisabledByContainer(withoutState: true)) {
            return true;
        }

        $disabled = $this->propValue('disabled');

        if ($disabled instanceof Closure && self::readsState($disabled)) {
            return false;
        }

        try {
            return (bool) $this->evaluate($disabled);
        } catch (TypeError) {
            return true;
        }
    }

    /**
     * Live validation through Precognition, plus a schema re-evaluation on a reactive() form so
     * `$get` closures recompute and afterStateUpdated hooks fire. v5's signature: a bare call fires
     * per keystroke, `live(onBlur: true)` on blur. `onBlur` with `debounce` is refused: the
     * debounce would be silently ignored.
     */
    public function live(bool $onBlur = false, int|string|null $debounce = null, bool|Closure $condition = true): static
    {
        if ($onBlur && $debounce !== null) {
            throw new InvalidArgumentException('A live field is either debounced or committed on blur, not both: onBlur takes effect and the debounce would never apply. Pass one of them.');
        }

        if ($debounce !== null && ! is_int($debounce) && ! preg_match('/^\d+m?s$/', $debounce)) {
            throw new InvalidArgumentException(sprintf('A live debounce is a number of milliseconds or a duration such as "500ms", not "%s".', $debounce));
        }

        $this->propUnlessResolved('live', $condition, false);

        if ($onBlur) {
            $this->prop('liveOnBlur', true);
        }

        if ($debounce !== null) {
            $this->prop('liveDebounce', $debounce);
        }

        return $this;
    }

    /**
     * Changing this field commits the form's non-navigating save. A trigger, not a scope: the
     * whole form state posts, as a submit does. `onBlur` waits for the field to be left. No
     * debounce: a debounced write is autosave, which is not built.
     */
    public function savesOnChange(bool $onBlur = false, bool|Closure $condition = true): static
    {
        $this->propUnlessResolved('savesOnChange', $condition, false);

        if ($onBlur) {
            $this->prop('savesOnBlur', true);
        }

        return $this;
    }

    /** For the form's guard: a trigger without an endpoint fails at build time. */
    public function triggersSave(): bool
    {
        return $this->propValue('savesOnChange') !== null;
    }

    /**
     * Server-side, on a reactive form, with `$state`, `$old`, `$get`, `$set`, `$operation` and the
     * component injected. Hooks append, as in v5; null clears them. Only values a `$set` wrote
     * reach the client.
     */
    public function afterStateUpdated(?Closure $callback): static
    {
        if ($callback === null) {
            $this->afterStateUpdated = [];

            return $this;
        }

        $this->afterStateUpdated[] = $callback;

        return $this;
    }

    /** Public: the caller is the owning Form or a sibling's `$set` cascade. */
    public function callAfterStateUpdated(FormState $state): void
    {
        $context = $this->reactiveContext();

        if ($context === null) {
            return;
        }

        $name = $this->propValue('name');

        foreach ($this->afterStateUpdated as $callback) {
            if (! $state->shouldRun($callback)) {
                continue;
            }

            $this->evaluate($callback, [
                ...$context->namedBag($this->statePathPrefix()),
                'state' => is_string($name) ? $state->get($name) : null,
                'old' => is_string($name) ? ($this->oldState[$name] ?? null) : null,
                'component' => $this,
            ]);
        }
    }

    /**
     * The field's own state: the form's value at its name, cast as validation casts it for
     * `$state`, else the value it renders with, its fill or default.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function closureState(): array
    {
        $name = $this->propValue('name');

        if (! is_string($name) || $name === '') {
            return parent::closureState();
        }

        $state = $this->reactiveContext()?->state;
        $default = $this->propValue('default');
        $raw = $state !== null && $state->isAvailable() ? $state->get($name) : ($default instanceof Closure ? null : $default);

        return ['state' => $this->castsStateToNumber() ? NumberCast::cast($raw, $this->castsStateToInteger()) : $raw, 'rawState' => $raw];
    }

    /** A hook is a reactive need even with no condition: it only runs on re-evaluation. */
    #[\Override]
    public function needsReactivity(): bool
    {
        return $this->afterStateUpdated !== [] || parent::needsReactivity();
    }

    /**
     * The value `$old` reports, captured before any hook runs.
     *
     * @param  array<string, mixed>  $state
     */
    public function rememberOldState(array $state): void
    {
        $this->oldState = $state;
    }

    /**
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function disabledOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->disabled(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    /**
     * A falsy resolved `live` drops the live modifiers too.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        // A derived label sits where a set one would, right after the name.
        if (($label = $this->getLabel()) !== null && ! array_key_exists('label', $props)) {
            $at = (int) array_search('name', array_keys($props), true) + 1;
            $props = [...array_slice($props, 0, $at), 'label' => $label, ...array_slice($props, $at)];
        } elseif ($label !== null) {
            $props['label'] = $label;
        }

        if ($this->isDisabledByContainer()) {
            $props['disabled'] = true;
        }

        // Before the live branch's early return, so the bag survives on a non-live field.
        $wrapper = $this->resolvedExtraAttributes('fieldWrapper');

        if ($wrapper !== []) {
            $props['extraFieldWrapperAttributes'] = (object) $wrapper;
        }

        // Only a field type that exposes extraInputAttributes() can have filled the slot.
        $input = $this->resolvedExtraAttributes('input');

        if ($input !== []) {
            $props['extraInputAttributes'] = (object) $input;
        }

        // v5's repeater and builder actions are server round trips that run the field's
        // afterStateUpdated() (`Repeater::getAddAction()` to `getReorderAction()`): here the reader
        // adds, deletes, clones and reorders in the browser, which then sends the field's own pass.
        if (($this instanceof Repeater || $this instanceof Builder) && $this->afterStateUpdated !== [] && ($props['live'] ?? false) !== true) {
            $props['liveItems'] = true;
        }

        if (($props['live'] ?? false) !== true) {
            unset($props['liveOnBlur'], $props['liveDebounce']);

            return $props;
        }

        // A container with no re-evaluation endpoint marked this position, so a live flag here
        // would reach the wire with nothing behind it. Checked on the resolved prop, so a
        // condition that resolves false serializes nothing.
        if (($container = $this->reactivityUnavailableIn()) !== null && $this->reactiveContext()?->reacts !== true) {
            $name = $props['name'] ?? null;

            throw new LogicException(sprintf(
                'The field "%s" cannot be live() inside %s, which owns no re-evaluation endpoint, so the flag would reach the wire with nothing to consume it. Put the field in a Form that declares reactive(), or drop live().',
                is_string($name) ? $name : '?',
                $container,
            ));
        }

        return $props;
    }

    /** The name the field's state is posted under, for the handlers that read it back. */
    public function stateName(): ?string
    {
        return $this->fieldName();
    }

    /**
     * On the base because Repeater, Builder, FileUpload and CanSaveToRelationship all rely on it.
     * Select narrows the return type.
     */
    protected function fieldName(): ?string
    {
        $name = $this->propValue('name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /** For a message or a key that interpolates the name, where an unnamed field reads as an empty string. */
    protected function nameOrEmpty(): string
    {
        return $this->fieldName() ?? '';
    }

    #[\Override]
    protected function forgetDefault(): void
    {
        $this->forgetProp('default');
    }

    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (is_bool($value)) {
            $this->prop('default', (int) $value);

            return;
        }

        if (is_int($value) || is_float($value) || is_string($value)) {
            $this->prop('default', $value);
        }
    }
}
