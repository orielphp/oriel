<?php

declare(strict_types=1);

namespace Oriel\Oriel\Actions;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use LogicException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Schema\Components\Action;

/**
 * An action open in the reader's modal stack, read by an action nested inside it: the action as
 * the page declares it, and the state its modal holds (ADR-0113). v5 reads that state off the
 * Livewire component every modal shares; here it rides the nested action's own request, so the
 * handler names the parent and the request supplies state, never a schema.
 */
final class MountedAction
{
    /** Where the nested action's request carries the chain, nearest first. */
    public const string REQUEST_KEY = '_oriel_parents';

    /** @var list<string>|null */
    private ?array $fieldNames = null;

    /**
     * @param  array<array-key, mixed>  $state
     */
    private function __construct(
        private readonly Action $action,
        private readonly array $state,
        private readonly int $position,
        private readonly bool $validates,
        private readonly bool $writes = false,
    ) {}

    /**
     * The parent `$action` names, over the state the request carries for it, or null when it
     * carries none: the parent is not open, as a v5 root action's `$parentAction` is null.
     *
     * @throws ValidationException when the chain is malformed
     */
    public static function fromRequest(Request $request, Action $action): ?self
    {
        $key = self::keyOf($action);
        $chain = $request->input(self::REQUEST_KEY);

        if ($chain === null) {
            return null;
        }

        $found = null;

        foreach (self::entries($chain) as $position => [$entryKey, $state]) {
            if ($entryKey !== $key) {
                continue;
            }

            if ($found !== null) {
                throw self::malformed();
            }

            $found = new self($action, $state, $position, validates: true, writes: true);
        }

        return $found;
    }

    /**
     * For the scope path, where the page resolved `$action` from its own schema. Raw only: a
     * reactive pass is not where a parent is judged.
     *
     * @internal
     *
     * @param  array<array-key, mixed>  $state
     */
    public static function forScope(Action $action, array $state): self
    {
        return new self($action, $state, 0, validates: false);
    }

    /**
     * For a nested action's mount pass (ADR-0114), the one place on the scope path a parent is
     * judged: validated at `$position`, its place in the chain nearest first, and never written.
     *
     * @internal
     *
     * @param  array<array-key, mixed>  $state
     */
    public static function forMount(Action $action, array $state, int $position): self
    {
        return new self($action, $state, $position, validates: true);
    }

    /**
     * The posted chain as `[key, state]` pairs, refusing any entry that is not one.
     *
     * @internal
     *
     * @return list<array{0: string, 1: array<array-key, mixed>}>
     *
     * @throws ValidationException
     */
    public static function entries(mixed $chain): array
    {
        if (! is_array($chain) || ! array_is_list($chain)) {
            throw self::malformed();
        }

        $entries = [];

        foreach ($chain as $entry) {
            $state = is_array($entry) ? ($entry['state'] ?? []) : null;

            if (! is_array($entry) || ! is_string($entry['key'] ?? null) || ! is_array($state)) {
                throw self::malformed();
            }

            $entries[] = [$entry['key'], $state];
        }

        return $entries;
    }

    public function getKey(): string
    {
        return self::keyOf($this->action);
    }

    public function getAction(): Action
    {
        return $this->action;
    }

    /**
     * The posted state cut to the fields the parent's schema declares, unvalidated.
     *
     * @return array<string, mixed>
     */
    public function getRawData(): array
    {
        return $this->cut($this->state);
    }

    /**
     * The posted state validated with the rules, messages and attributes the parent's schema
     * composes, as its own submit would, numbers cast as validated() casts them. An invalid parent
     * is reported under its place in the chain, which the renderer paints on its own fields.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function getValidatedData(): array
    {
        if (! $this->validates) {
            throw new LogicException(sprintf('The action "%s" was read inside a nested modal\'s re-evaluation, where getValidatedData() is not offered: a reactive pass is not where a parent is judged. Read it in the nested action\'s mountUsing(), or in its handler through MountedAction::fromRequest().', $this->getKey()));
        }

        $form = $this->action->modalSchemaForm();
        $request = Request::create('/', 'POST', $this->state);
        $validator = Validator::make($request->all(), $form->getValidationRules($request), $form->getValidationMessages($request), $form->getValidationAttributes($request));

        if ($validator->fails()) {
            $messages = [];

            foreach ($validator->errors()->messages() as $field => $list) {
                $messages[self::REQUEST_KEY.'.'.$this->position.'.'.$field] = $list;
            }

            throw ValidationException::withMessages([...$messages, self::REQUEST_KEY => [__('oriel::actions.parent_needs_attention')]]);
        }

        /** @var array<string, mixed> $validated */
        $validated = $form->castNumericState($validator->validated());

        return $validated;
    }

    /**
     * Fills the parent's open modal with the values that name its fields, as v5's fillData()
     * hydrates its schema. Nothing is written here: the parent validates them at its own submit.
     *
     * @param  array<array-key, mixed>  $data
     */
    public function fillData(array $data): void
    {
        if (! $this->writes) {
            throw new LogicException(sprintf('fillData() writes back only from the nested action\'s handler, through MountedAction::fromRequest(); "%s" was read on a re-evaluation or a mount pass, which write nothing.', $this->getKey()));
        }

        $values = [];

        foreach ($this->fieldNames() as $name) {
            if (Arr::has($data, $name)) {
                $values[$name] = Arr::get($data, $name);
            }
        }

        Effect::fillModal($this->getKey(), $values)->send();
    }

    /**
     * @param  array<array-key, mixed>  $state
     * @return array<string, mixed>
     */
    private function cut(array $state): array
    {
        $cut = [];

        foreach ($this->fieldNames() as $name) {
            if (Arr::has($state, $name)) {
                Arr::set($cut, $name, Arr::get($state, $name));
            }
        }

        return $cut;
    }

    /**
     * Every field the parent's schema names, as its validation keys them.
     *
     * @return list<string>
     */
    private function fieldNames(): array
    {
        if ($this->fieldNames !== null) {
            return $this->fieldNames;
        }

        $request = Request::create('/', 'POST', $this->state);
        $names = array_keys($this->action->modalSchemaForm()->getValidationRules($request));

        return $this->fieldNames = array_values(array_filter($names, static fn (string $name): bool => ! str_contains($name, '*')));
    }

    private static function keyOf(Action $action): string
    {
        return $action->requireParentScopeKey();
    }

    private static function malformed(): ValidationException
    {
        return ValidationException::withMessages([self::REQUEST_KEY => [__('oriel::actions.parent_chain_malformed')]]);
    }
}
