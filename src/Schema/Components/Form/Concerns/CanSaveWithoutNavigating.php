<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Form\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Components\Action;
use Oriel\Oriel\Schema\Components\Fields\Field;

/**
 * A form that commits without a page visit (ADR-0068).
 *
 * Oriel's THIRD non-navigating write, after ADR-0033's cell edit and ADR-0055's
 * record reorder, and the first one outside a table. It reuses their shape
 * deliberately: the author declares the endpoint with a `*Using(url)` setter,
 * core owns a boundary that refuses or returns the thing to persist, and the
 * application's own controller performs the write. What is new is only that the
 * unit is a FORM rather than a cell or a row order.
 *
 * THE BODY IS THE FORM'S ORDINARY POSTED STATE, which is the whole reason this
 * composes rather than competes (ADR-0068 D1). A non-navigating save sends
 * exactly what a submit sends, through a different transport, so there is no
 * second state model to keep in step: the same FormRequest validates both, the
 * ADR-0048 client filter applies to both, and a field gains nothing new to
 * declare. The four consumer shapes that asked for this were measured before it
 * was designed and three of the four post their whole form, so the whole form is
 * the unit rather than the field.
 *
 * Filament v5 has no counterpart to port. There is no `partiallySave`, no
 * per-step save, and no autosave anywhere in the monorepo at v5.7.6; a v5 author
 * who wants one writes their own Livewire method. v5 does the work in a stateful
 * component that Oriel does not have, so this is a design rather than a port
 * (rule 10). The one place v5 IS the model is authorization, below.
 */
trait CanSaveWithoutNavigating
{
    /** @var list<string> */
    private const SAVE_METHODS = ['post', 'put', 'patch'];

    /**
     * Request keys that are never form state, so they neither reach the write
     * nor make an otherwise valid body refuse. Laravel's own two, plus the
     * reactive envelope, which a reactive form's client may carry.
     *
     * @var list<string>
     */
    private const RESERVED_KEYS = ['_token', '_method', '_oriel_reactive'];

    private ?Closure $authorizeSaveCallback = null;

    private bool $saveAuthorizationWaived = false;

    /**
     * Declares where a non-navigating save posts. Mirrors the two shipped
     * endpoint-declaration setters exactly, `Column::updateStateUsing()` and
     * `Table::reorderUsing()`, including the `{url, method}` wire pair, so a
     * reader who knows one knows this.
     *
     * The verb list is closed because the renderer sends this through the
     * non-visit seam rather than through a form element, so a verb the seam
     * cannot express is author misuse and fails here rather than at runtime.
     * `delete` is absent deliberately: this endpoint carries state to persist.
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
     * The per-record authorization check, evaluated SERVER SIDE inside the
     * boundary before anything is written (ADR-0068 D3). Never serialized: it is
     * a decision, not a prop, and a client that could read it could not be
     * trusted with it anyway.
     *
     * The closure receives `$viewer` (the request's authenticated user, possibly
     * null), `$record` and `$request`, resolved by name or by type through the
     * ordinary evaluate() bag. ANYTHING OTHER THAN A LITERAL TRUE REFUSES, which
     * is what makes the nullable viewer fail closed structurally rather than by
     * the author's care: `fn (?User $viewer, $record) => $viewer?->is($record->owner)`
     * returns null for a signed-out reader, and null is a refusal here (the
     * security audit's M2 pattern).
     *
     * v5 IS the model for this half, and only this half. `Filament\Actions\Action`
     * re-checks its authorization at the Livewire write entry point rather than
     * only at render time (`InteractsWithActions::mountAction()` and
     * `callMountedAction()` both call `isDisabled()`, and the latter re-checks
     * `isAuthorized()` outright), so a hidden button is not the guard. Oriel does
     * the same thing here. What Oriel does NOT reproduce is v5's inline-edit
     * column, which its own source comment records as skipping Policies
     * altogether: "Inline editable columns do not automatically check Laravel
     * Model Policies before saving. Only the disabled() state is checked."
     * Parity is the floor, not the ceiling.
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
     * States that this save needs no per-record check, for a surface where that
     * is genuinely true.
     *
     * THIS EXISTS SO THAT OMISSION IS NOT A DECISION. v5 defaults an action's
     * authorization to null, meaning allowed for everyone, and says so in a
     * comment; the cost of that default is that a form which SHOULD have been
     * guarded and simply was not looks identical to one that needed nothing. A
     * form declaring saveUsing() with neither this nor authorizeSaveUsing()
     * refuses to serialize, so the author states which of the two they meant.
     * The loud-miss posture is the same one chrome() takes toward a missing
     * translation.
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
     * Authorizes a non-navigating save and returns the state to persist
     * (ADR-0068 D1/D3), the third member of the `validateEdit()` /
     * `validateReorder()` family and shaped like both: it refuses, or it hands
     * back exactly what may be written, and the APPLICATION'S CONTROLLER does
     * the writing (the ADR-0055/0067 lineage).
     *
     * Two refusals, in this order, and both are security checks rather than
     * validation niceties.
     *
     * AUTHORIZATION FIRST, before the body is even looked at, so an unauthorized
     * reader learns nothing about which keys a form would have accepted.
     *
     * SCOPE SECOND: the body is bounded to the fields THIS form declares, read off
     * the server's own schema and never off the request. It has TWO TIERS, and the
     * difference is which bodies an honest client can produce.
     *
     * A key naming NO field at all refuses the whole write, which is
     * `validateReorder()`'s posture and the stronger one: dropping it would let a
     * stale or forged body half-succeed silently. No honest client sends one,
     * because the client builds the body from the same schema this reads.
     *
     * A key naming a DECLARED BUT DISABLED field is DROPPED instead, because an
     * honest client does send one: a disabled field's value is in the form's state
     * and travels with every submit, so refusing would break the ordinary case
     * rather than catching an attack. Dropping is the safe half of the pair — the
     * value never reaches the record either way, which is more than the submit path
     * itself guarantees, and more than v5's inline edit does with anything but
     * `disabled()`.
     *
     * Rules are NOT run here. ADR-0005 makes the application's FormRequest the
     * sole validation authority for a form, D1 makes this body identical to a
     * submit's, and the consequence is the good one: the same FormRequest
     * validates both transports, so the two cannot drift. A controller
     * type-hinting its FormRequest has already validated by the time this runs.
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

        $declared = $this->declaredFieldNames();
        $writable = $this->savableFieldNames();
        $state = [];

        foreach ($request->all() as $key => $value) {
            if (in_array($key, self::RESERVED_KEYS, true)) {
                continue;
            }

            if (! in_array($key, $declared, true)) {
                throw new AuthorizationException(__('oriel::forms.save_field_not_writable', ['field' => $key]));
            }

            if (! in_array($key, $writable, true)) {
                continue;
            }

            $state[$key] = $value;
        }

        return $state;
    }

    /**
     * The field names this form will accept a save for: every named field in the
     * schema that is neither disabled nor dehydrated(false).
     *
     * The walk is seedComponents() rather than subtreeComponents(), and the
     * difference matters. A field that owns state beneath itself is a LEAF here,
     * so a Repeater contributes its own name once and carries its rows as that
     * name's value, exactly as a submit posts it. Descending into the item
     * template instead would declare the authoring names (`detail`) that never
     * appear in a body, and would not declare the one that does (`items`).
     *
     * @return list<string>
     */
    public function savableFieldNames(): array
    {
        return $this->fieldNames(writableOnly: true);
    }

    /**
     * Every named field in the form, disabled ones included. This is the set a
     * body is allowed to MENTION; savableFieldNames() is the narrower set it is
     * allowed to WRITE.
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

            // Disabled fields are dropped (ADR-0068), and so are fields the author
            // marked dehydrated(false) (ADR-0073): both are values the form carries
            // but the application must never be handed to write.
            if ($writableOnly && ($component->isDisabled() || ! $component->isDehydrated())) {
                continue;
            }

            $names[] = $name;
        }

        return array_values(array_unique($names));
    }

    /**
     * The construction guards, run at serialization because a trigger is
     * declared on a descendant and may be added after the form is (ADR-0068).
     *
     * All three failures are silent-dead-feature shapes rather than crashes,
     * which is exactly the class of bug a guard is worth writing for: a trigger
     * with no endpoint clicks into nothing, an endpoint with no trigger is dead
     * wire that canonical minimisation would otherwise carry forever, and an
     * endpoint with no authorization decision is the one that matters.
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

    private function saveTriggerCount(): int
    {
        $found = 0;

        foreach ($this->subtreeComponents() as $component) {
            if ($component instanceof Field && $component->triggersSave()) {
                $found++;

                continue;
            }

            if ($component instanceof Action && $component->savesEnclosingForm()) {
                $found++;
            }
        }

        return $found;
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
