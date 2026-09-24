<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasExtraContent;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Enums\Operation;
use Oriel\Oriel\Schema\Support\FormState;

/**
 * Shared base for form field builders. It holds the props every field type
 * carries; type-specific props (placeholder, rows, default) live on the
 * concrete builders.
 *
 * Per ADR-0005 the boolean indicators are emitted only when true, and the
 * name is the state path that ties the form value, the FormRequest rule
 * key, and the Inertia error-bag key together.
 */
abstract class Field extends Component
{
    use Concerns\CanBeValidated;
    use Concerns\HasErrorMessageContent;
    use Concerns\HasHint;
    use HasExtraContent;
    use HasLabel;

    /**
     * Appended to, never replaced, matching v5.
     *
     * @var list<Closure>
     */
    private array $afterStateUpdated = [];

    /** @var array<string, mixed> */
    private array $oldState = [];

    /** The name before a relation container placed the field under its path. */
    private ?string $authoredName = null;

    /**
     * The name is the essential argument and comes first, Filament-style
     * (TextInput::make('email')). It is the state path binding the form value,
     * the FormRequest rule key, and the Inertia error-bag key together, so a
     * nameless field is author misuse and fails fast, in the same spirit as
     * Table::make()'s empty-id guard.
     */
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

    public function name(string $name): static
    {
        return $this->prop('name', $name);
    }

    /**
     * Places the field under a relation container's path (ADR-0104), always
     * from the name its author gave it, so a second placement renames rather
     * than stacks and an author's own dotted name is nested whatever it starts
     * with, as v5's state path nests it.
     */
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
     * Author-supplied attributes on the field's WRAPPER (ADR-0085), v5's
     * `extraFieldWrapperAttributes()`. RAW, per ADR-0083 D1.
     *
     * The wrapper and not the control, and the asymmetry is deliberate rather
     * than a first slice that will grow sideways later. Oriel draws every
     * field's label, hint, helper text and error through ONE shared frame
     * (ADR-0081, `fields/OrielFieldFrame.vue`), so this setter lands on sixteen
     * field types through a single element. v5's `extraInputAttributes()` has no
     * such element: it reaches the control inside each field, which is sixteen
     * different pieces of markup, and it is filed rather than built here.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraFieldWrapperAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('fieldWrapper', $attributes, $merge);
    }

    public function disabled(bool|Closure $disabled = true): static
    {
        return $this->propUnlessResolved('disabled', $disabled, false);
    }

    /**
     * Whether this field refuses input, under v5's own name for the question
     * (`Filament\Schemas\Components\Concerns\CanBeDisabled::isDisabled()`).
     *
     * Added for the ADR-0068 write boundary, which must not accept a save for a
     * field the form does not offer. A Closure condition resolves through the
     * ordinary evaluation bag, the same one resolveProps() uses, so a condition
     * reading `$get` answers correctly inside a reactive pass and falls back to
     * the unavailable context outside one.
     */
    public function isDisabled(): bool
    {
        return $this->evaluate($this->propValue('disabled'), $this->evaluationBag()) === true;
    }

    /**
     * Opts the field into live behaviour: live validation via Precognition, and,
     * on a form that declares `reactive()`, a schema re-evaluation so that
     * `visible()`, `hidden()` and `disabled()` closures reading `$get` are
     * recomputed and `afterStateUpdated` hooks fire (ADR-0048 D1/D3).
     *
     * THE SIGNATURE IS FILAMENT v5's EXACTLY, verified at v5.7.4
     * (`Filament\Schemas\Concerns\HasStateBindingModifiers::live()`), and that is
     * a BREAKING change from Oriel's own `live(bool $live = true)`: the first
     * positional parameter used to be the condition and is now `$onBlur`. Elected
     * at the ADR-0048 checkpoint over a non-breaking condition-first ordering,
     * and the migration cost was measured before electing it rather than
     * estimated: there is no positional call site in any of the three repos, so
     * nothing had to change. Every idiomatic v5 call reads the same in both
     * frameworks because v5's own docs teach named arguments,
     * `live(onBlur: true)` and `live(debounce: 500)`.
     *
     * The TRIGGER follows v5 too: a bare `live()` fires per keystroke, where
     * Oriel's old `live()` fired on blur only. `live(onBlur: true)` is the old
     * behaviour under its v5 name.
     *
     * `onBlur` and `debounce` together are REFUSED rather than silently resolved.
     * v5 accepts both and its `getStateBindingModifiers()` tests `isLiveOnBlur`
     * first, so the debounce it was handed can never apply; reproducing that
     * would ship a parameter that is inert in a combination the author asked for
     * explicitly, which is the line the project doctrine draws.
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
     * Opts the field into being a TRIGGER for its form's non-navigating save
     * (ADR-0068 D4): changing this field commits the form, with no page visit and
     * no submit button. The settings toggle that saves the moment a reader flips
     * it, which is the shape three of the audit's four consumers do NOT have and
     * the one it does is the cleanest single-field mapping there is.
     *
     * IT IS A TRIGGER, NOT A SCOPE. What gets posted is the form's whole state,
     * exactly as a submit posts it, because D1 made the body the same body. A
     * field saying this is saying "when I change, save", never "save only me";
     * anything else would be a second state model, which is the reconciliation
     * D1 refused.
     *
     * The signature deliberately echoes `live()`'s, since the two answer the same
     * question about the same event: `savesOnChange()` commits per change, and
     * `savesOnChange(onBlur: true)` waits for the field to be left, which is what
     * a text input wants and what a toggle does not need.
     *
     * NO DEBOUNCE PARAMETER, and its absence is a decision rather than an
     * omission. A debounced write is the autosave shape, which ADR-0068 D4 filed
     * with its route named (the ADR-0059 poll-stop discipline), and putting a
     * debounce here would ship half of it under a name that does not say so.
     */
    public function savesOnChange(bool $onBlur = false, bool|Closure $condition = true): static
    {
        $this->propUnlessResolved('savesOnChange', $condition, false);

        if ($onBlur) {
            $this->prop('savesOnBlur', true);
        }

        return $this;
    }

    /**
     * Whether this field asks its form to save when it changes, used by the
     * form's construction guard so that a trigger without an endpoint fails at
     * build time rather than clicking into a dead handler.
     */
    public function triggersSave(): bool
    {
        return $this->propValue('savesOnChange') !== null;
    }

    /**
     * Runs server side when this field's value changes on a reactive form
     * (ADR-0048 D4), with `$state`, `$old`, `$get`, `$set`, `$operation` and the
     * component itself injected through the ADR-0017 D1 order. Filament v5's
     * shape, verified at v5.7.4: hooks APPEND rather than replace, and passing
     * null clears them.
     *
     * v5's `$livewire` injection does not port; there is no persistent component
     * to hand over. Nothing about this method reaches the wire: a hook is server
     * side logic, and the only thing the client ever sees is the values a `$set`
     * left in the re-serialized props.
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

    /**
     * Fires this field's hooks against the pass's state. Public because the
     * caller is either the owning Form or a sibling field's `$set` cascade,
     * neither of which is an ancestor.
     */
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
     * A registered hook is a reactive need even with no condition anywhere
     * (ADR-0048): the hook only ever runs on a re-evaluation.
     */
    public function needsReactivity(): bool
    {
        return $this->afterStateUpdated !== [] || parent::needsReactivity();
    }

    /**
     * The pre-update value `$old` reports, captured by the Form before any hook
     * runs. v5 captures the same thing in Livewire's `updating` hook and reads it
     * back through `getOldState()`.
     *
     * @param  array<string, mixed>  $state
     */
    public function rememberOldState(array $state): void
    {
        $this->oldState = $state;
    }

    /**
     * Disables the field only for the given operations (ADR-0048 D5), matching
     * v5's `disabledOn()`. It lives here rather than beside visibleOn() because
     * disabled() lives here.
     *
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function disabledOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->disabled(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    /**
     * The live modifiers only mean something on a live field, so a resolved
     * falsy `live` takes them with it rather than leaving an orphaned
     * `liveOnBlur` on the wire (ADR-0002 canonical form).
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        // ADR-0085, before the live branch's early return, so a bag survives on
        // a field that declared no live modifiers.
        $wrapper = $this->resolvedExtraAttributes('fieldWrapper');

        if ($wrapper !== []) {
            $props['extraFieldWrapperAttributes'] = (object) $wrapper;
        }

        if (($props['live'] ?? false) !== true) {
            unset($props['liveOnBlur'], $props['liveDebounce']);

            return $props;
        }

        // THE INERT-FLAG REFUSAL (the fifth election, 0c C2). A container that
        // owns no re-evaluation endpoint has marked this position, so the flag
        // would reach the wire with nothing on the other end. A state-READING
        // conditional in the same position already throws through FormState, and
        // this is the half that used to be silent.
        //
        // The condition is resolved by now, so `live(condition: fn () => false)`
        // in a modal schema is legal and serializes nothing, which is the whole
        // point of checking the resolved prop rather than the setter.
        if (($container = $this->reactivityUnavailableIn()) !== null && $this->reactiveContext() === null) {
            $name = $props['name'] ?? null;

            throw new LogicException(sprintf(
                'The field "%s" cannot be live() inside %s, which owns no re-evaluation endpoint, so the flag would reach the wire with nothing to consume it. Put the field in a Form that declares reactive(), or drop live().',
                is_string($name) ? $name : '?',
                $container,
            ));
        }

        return $props;
    }

    /**
     * The field's declared name, or null when it has none yet.
     *
     * ONE COPY, on the base. Repeater, Builder and FileUpload each declared this
     * private helper with a byte-identical body, and `CanSaveToRelationship`
     * called `$this->fieldName()` while declaring nothing, so the trait rested
     * on an implicit contract three separate classes happened to satisfy. Every
     * field extends this class, so the base is where the contract belongs.
     * Select narrows the return to a non-null string for message interpolation,
     * which a return type may legally do.
     */
    protected function fieldName(): ?string
    {
        $name = $this->propValue('name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * ADR-0029 fill: the base mapping serves the always-stored scalar
     * defaults (Select, Radio). A boolean maps to int 1/0, matching Radio's
     * boolean() sugar; any other scalar passes through; a value that does not
     * fit is ignored per the fill tolerance contract, because record state is
     * looser than an author-supplied default.
     */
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
