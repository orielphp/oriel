<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Form\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Effects\Effect;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Table;
use Oriel\Oriel\Schema\Entries\RepeatableEntry;
use Oriel\Oriel\Schema\Support\WriteResponse;

/**
 * A form that commits without a page visit, shaped like the cell edit and the record reorder: a
 * `*Using(url)` setter, a core boundary that refuses or returns what to persist, and the
 * application's controller writing it. The body is the form's ordinary posted state, so the same
 * FormRequest validates both transports.
 */
trait CanSaveWithoutNavigating
{
    /** @var list<string> */
    private const SAVE_METHODS = ['post', 'put', 'patch'];

    /**
     * Never form state: Laravel's two plus the reactive envelope.
     *
     * @var list<string>
     */
    private const RESERVED_KEYS = ['_token', '_method', '_oriel_reactive'];

    private ?Closure $authorizeSaveCallback = null;

    private bool $saveAuthorizationWaived = false;

    /**
     * Shaped like updateStateUsing() and reorderUsing(), with the `{url, method}` wire pair. The
     * verbs are closed because the non-visit seam sends it; `delete` carries no state to persist.
     */
    public function saveUsing(string $url, string $method = 'post'): static
    {
        if ($url === '') {
            throw new InvalidArgumentException('A non-navigating save needs the URL its state posts to.');
        }

        if (! in_array($method, self::SAVE_METHODS, true)) {
            throw new InvalidArgumentException(sprintf('A non-navigating save uses one of %s, not "%s".', implode(', ', self::SAVE_METHODS), $method));
        }

        $save = ['url' => $url];

        if ($method !== 'post') {
            $save['method'] = $method;
        }

        return $this->prop('save', $save);
    }

    /**
     * Evaluated server side in the boundary before anything is written; never serialized. Receives
     * `$viewer` (possibly null), `$record` and `$request`. Anything but a literal true refuses, so
     * a null from a signed-out viewer fails closed. Authorization is re-checked at the write entry
     * point, as v5's actions re-check it; v5's inline-edit columns skip policies, which is not
     * reproduced.
     */
    public function authorizeSaveUsing(Closure $callback): static
    {
        if ($this->saveAuthorizationWaived) {
            throw new InvalidArgumentException('A save declares either authorizeSaveUsing() or saveWithoutAuthorization(), never both.');
        }

        $this->authorizeSaveCallback = $callback;

        return $this;
    }

    /**
     * Makes "no check needed" an explicit statement: a form with saveUsing() and neither this nor
     * authorizeSaveUsing() refuses to serialize.
     */
    public function saveWithoutAuthorization(): static
    {
        if ($this->authorizeSaveCallback !== null) {
            throw new InvalidArgumentException('A save declares either authorizeSaveUsing() or saveWithoutAuthorization(), never both.');
        }

        $this->saveAuthorizationWaived = true;

        return $this;
    }

    public function isSavableWithoutNavigating(): bool
    {
        return $this->hasProp('save');
    }

    /**
     * Authorizes a save and returns what to persist; the application's controller writes it.
     * Authorization first, before the body is read. Then scope, from the server's own schema: a
     * key naming no field refuses the whole write (no honest client sends one); a key naming a
     * disabled field is dropped (an honest client does send it), as is a hidden one and, inside a
     * row, either. Rules are not run here: the controller's FormRequest has already validated, and
     * from one the values are its validated() ones, so a field it has no rule for is not written.
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function validateSave(Request $request, mixed $record = null): array
    {
        if (! $this->isSavableWithoutNavigating()) {
            throw new InvalidArgumentException('This form declares no saveUsing() endpoint, so it has no non-navigating save to validate.');
        }

        $this->assertSaveAuthorizationDeclared();

        if ($this->authorizeSaveCallback !== null && $this->evaluate($this->authorizeSaveCallback, [
            'viewer' => $request->user(),
            'record' => $record,
            'request' => $request,
        ]) !== true) {
            throw new AuthorizationException(__('oriel::forms.save_not_allowed'));
        }

        $body = Arr::except($request->all(), self::RESERVED_KEYS);
        $state = self::scopedState($body, $this->declaredFieldNames(), $this->savableFieldNames());

        $state = $this->withoutUnwritablePaths($request, $state);

        if (! $request instanceof FormRequest) {
            return $state;
        }

        return self::validatedPaths($state, (array) $request->validated());
    }

    /**
     * The whole server side of a save, and the one answer to it, the twin of Table::respondToEdit():
     * validateSave(), the write, then the response. A success is 200 with `{state?, oriel?}` (an
     * empty object when there is neither); a ValidationException (your write's, since a FormRequest
     * type-hinted on the route has already answered its own 422) is 422 with `message`, `errors`
     * and a danger toast; an AuthorizationException (the form's check, a key naming no field, your
     * write) is 403 with `message` and a toast; anything else propagates as a 500, whose body no
     * client shows.
     *
     * The write defaults to forceFill()->save() on a model. A closure replaces it and may ask for
     * `$record`, `$state` and `$request`; an array it returns is the answer's `state`, which the
     * renderer writes back over the named fields. `$with` is a list of `Notification` and `Effect`
     * objects carried in the answer's inline `oriel` bag.
     *
     * @param  list<Notification|Effect>  $with
     */
    public function respondToSave(Request $request, mixed $record = null, ?Closure $write = null, array $with = []): JsonResponse
    {
        try {
            $state = $this->validateSave($request, $record);

            if ($write !== null) {
                $answer = $this->evaluate($write, ['record' => $record, 'state' => $state, 'request' => $request]);
            } elseif ($record instanceof Model) {
                $record->forceFill($state)->save();
            } else {
                throw new InvalidArgumentException('respondToSave() writes a model by default. Pass a write closure for a record that is not one.');
            }
        } catch (ValidationException $exception) {
            return WriteResponse::invalid($exception, __('oriel::forms.save_rejected_title'), __('oriel::forms.save_rejected_body'));
        } catch (AuthorizationException $exception) {
            return WriteResponse::forbidden($exception, $record);
        }

        return WriteResponse::accepted(is_array($answer ?? null) && $answer !== [] ? ['state' => $answer] : [], $with);
    }

    /**
     * A dotted field (`meta.color`, a relationship container's `team.name`) posts as a nested
     * object, so a key that only prefixes declared names is walked rather than refused.
     *
     * @param  array<array-key, mixed>  $body
     * @param  list<string>  $declared
     * @param  list<string>  $writable
     * @return array<array-key, mixed>
     *
     * @throws AuthorizationException
     */
    private static function scopedState(array $body, array $declared, array $writable, string $prefix = ''): array
    {
        $state = [];

        foreach ($body as $key => $value) {
            $path = $prefix.$key;

            if (in_array($path, $declared, true)) {
                if (in_array($path, $writable, true)) {
                    $state[$key] = $value;
                }

                continue;
            }

            $prefixesDeclared = array_any($declared, static fn (string $name): bool => str_starts_with($name, $path.'.'));

            if (! is_array($value) || ! $prefixesDeclared) {
                throw new AuthorizationException(__('oriel::forms.save_field_not_writable', ['field' => $path]));
            }

            $nested = self::scopedState($value, $declared, $writable, $path.'.');

            if ($nested !== []) {
                $state[$key] = $nested;
            }
        }

        return $state;
    }

    /**
     * The validated value at every path the state still holds, so a row path dropped as
     * unwritable stays dropped.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $state
     * @param  array<array-key, mixed>  $validated
     * @return array<TKey, mixed>
     */
    private static function validatedPaths(array $state, array $validated): array
    {
        $kept = [];

        foreach ($state as $key => $value) {
            if (! array_key_exists($key, $validated)) {
                continue;
            }

            $kept[$key] = is_array($value) && is_array($validated[$key]) ? self::validatedPaths($value, $validated[$key]) : $validated[$key];
        }

        return $kept;
    }

    /**
     * Named fields that are dehydrated, so not disabled unless opted back in. A subtree-owning
     * field is a leaf: a Repeater contributes `items` once, as a submit posts it, not its
     * template's authoring names.
     *
     * @return list<string>
     */
    public function savableFieldNames(): array
    {
        return $this->fieldNames(writableOnly: true);
    }

    /**
     * What a body may mention; savableFieldNames() is what it may write.
     *
     * @return list<string>
     */
    public function declaredFieldNames(): array
    {
        return $this->fieldNames(writableOnly: false);
    }

    /**
     * @return list<string>
     */
    private function fieldNames(bool $writableOnly): array
    {
        $names = [];

        foreach ($this->seedComponents() as $component) {
            if (! $component instanceof Field) {
                continue;
            }

            $name = $component->propValue('name');

            if (! is_string($name) || $name === '') {
                continue;
            }

            // Values the form carries that the application must never be handed to write.
            if ($writableOnly && ! $component->isDehydrated()) {
                continue;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    /**
     * Run at serialization, since a trigger may be added to a descendant after the form. Each
     * failure is a silently dead feature: a trigger with no endpoint, an endpoint with no trigger,
     * an endpoint with no authorization decision.
     *
     * @throws InvalidArgumentException
     */
    private function assertSaveIsCoherent(): void
    {
        $triggers = $this->saveTriggerCount();

        if (! $this->isSavableWithoutNavigating()) {
            if ($triggers > 0) {
                throw new InvalidArgumentException('This form has a save trigger (savesOnChange() on a field, or savesForm() on an action) but declares no saveUsing() endpoint, so the trigger would commit to nowhere.');
            }

            return;
        }

        $this->assertSaveAuthorizationDeclared();

        if ($triggers === 0) {
            throw new InvalidArgumentException('This form declares saveUsing() but nothing triggers it. Give a field savesOnChange(), or put an action carrying savesForm() in the schema.');
        }
    }

    /**
     * This form's own triggers: a form inside it counts its own, and an action's modal draws
     * outside it, so a trigger there never reaches it (the action refuses one by name).
     */
    private function saveTriggerCount(): int
    {
        $found = 0;
        $pending = [...$this->componentChildren(), ...$this->slotComponents()];

        while (($component = array_shift($pending)) !== null) {
            if ($component instanceof Form) {
                continue;
            }

            if ($component instanceof Action) {
                $found += $component->savesEnclosingForm() ? 1 : 0;

                continue;
            }

            if ($component instanceof Field && $component->triggersSave()) {
                $found++;
            }

            array_push($pending, ...self::saveTriggerNeighbours($component));
        }

        return $found;
    }

    /**
     * Where a save trigger can sit beside a component's children: the actions a table and a
     * value's own click draw (a column's, an entry's, a stat's) and a repeatable entry's item
     * template. One walk for the form's count and the page's orphan check.
     *
     * @internal
     *
     * @return list<Component>
     */
    public static function saveTriggerNeighbours(Component $component): array
    {
        return [
            ...$component->actionSearchChildren(),
            ...($component instanceof Table ? $component->columnActions() : []),
            ...($component instanceof RepeatableEntry ? $component->itemTemplate() : []),
            ...(method_exists($component, 'cellAction') && ($cell = $component->cellAction()) instanceof Action ? [$cell] : []),
        ];
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertSaveAuthorizationDeclared(): void
    {
        if ($this->authorizeSaveCallback === null && ! $this->saveAuthorizationWaived) {
            throw new InvalidArgumentException('A form declaring saveUsing() must also declare authorizeSaveUsing() to state who may write, or saveWithoutAuthorization() to state that nobody needs checking. Omitting both would make an unguarded write indistinguishable from one that needs no guard.');
        }
    }
}
