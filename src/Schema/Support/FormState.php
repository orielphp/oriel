<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Support\Arr;
use LogicException;

/**
 * The submitted form state a reactive serialization pass evaluates against: what makes `visible(fn
 * (Get $get) => ...)` mean something. A reactive re-evaluation posts the form's current state, and
 * this holds it for that one pass.
 *
 * State keys are flat and dotted, as the renderer holds them (`fields["items.0.title"]` is a
 * literal top-level key), so `$get('items.2.type')` is a plain key lookup. Arr's dotted access is
 * the fallback for a nested payload, so both read the same.
 *
 * Mutability is deliberate and narrow: `$set` inside an `afterStateUpdated` closure writes here,
 * and the props serialized afterwards read it, which is how a server-side hook reaches the client.
 */
final class FormState
{
    /** @var array<string, mixed> */
    private array $state;

    /**
     * The paths $set has written, in write order. The renderer overwrites only these in a live
     * form rather than treating the whole patch as authoritative, because the reader may have
     * typed into another field while the request was in flight.
     *
     * @var list<string>
     */
    private array $written = [];

    /**
     * v5's guard against a hook re-running on state it has already seen, ported as-is, keyed by
     * `spl_object_id($callback) . md5(json_encode($state))`. A cascade is opt-in, so this bounds
     * one an author asked for, where two hooks setting each other would otherwise recurse until the
     * stack ran out.
     *
     * @var array<string, true>
     */
    private array $ran = [];

    private bool $available = true;

    /**
     * @param  array<string, mixed>  $state
     */
    private function __construct(array $state, private readonly ?string $updatedPath = null, private readonly ?string $calledAction = null, private readonly ?int $calledItem = null, private readonly ?string $calledField = null)
    {
        $this->state = $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function make(array $state = [], ?string $updatedPath = null, ?string $calledAction = null, ?int $calledItem = null, ?string $calledField = null): self
    {
        return new self($state, $updatedPath === '' ? null : $updatedPath, $calledAction === '' ? null : $calledAction, $calledItem, $calledField);
    }

    /**
     * The state of a form that has none: reads refuse rather than answer null. A form assembled
     * outside a Page has nowhere to re-evaluate, so a `visible(fn (Get $get) => $get('type') ===
     * 'company')` on it can never be recomputed; answering null would make the field silently
     * invisible for the life of the page while looking like a working condition. Throwing names
     * the missing piece when the closure runs.
     */
    public static function unavailable(): self
    {
        $state = new self([]);
        $state->available = false;

        return $state;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function get(string $path): mixed
    {
        $this->assertAvailable();

        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $this->state)) {
            return $this->state[$path];
        }

        return Arr::get($this->state, $path);
    }

    public function set(string $path, mixed $value): void
    {
        $this->assertAvailable();

        if ($path === '') {
            return;
        }

        // Written flat, the shape the renderer holds and get() reads first, so a $set is visible
        // to a later $get in the same pass without relying on Arr's nested reading.
        $this->state[$path] = $value;
        $this->written[] = $path;
    }

    /**
     * Adds the entries whose paths the posted state does not carry, leaving every posted value as
     * it was. A path is carried when it or its root is posted: a repeater posts its rows under its
     * own name, and a flat seed path beside them would be read first by get(), answering every row
     * condition.
     *
     * @param  array<string, mixed>  $values
     */
    public function fillAbsent(array $values): void
    {
        foreach ($values as $path => $value) {
            $path = (string) $path;

            if (array_key_exists($path, $this->state) || array_key_exists(StatePath::owner($path), $this->state)) {
                continue;
            }

            $this->state[$path] = $value;
        }
    }

    /**
     * The state path whose change triggered this pass, or null on an ordinary first render. Only
     * the field at this path fires its `afterStateUpdated` hooks, so a re-evaluation does not
     * replay every hook on the form.
     */
    public function updatedPath(): ?string
    {
        return $this->updatedPath;
    }

    /**
     * The key of the action whose click sent this pass, an action that writes form state with
     * `$set`, or null. Its closure runs once the state is pushed, before the form serializes.
     */
    public function calledAction(): ?string
    {
        return $this->calledAction;
    }

    /** The item an item action was clicked in, by position, or null for any other action. */
    public function calledItem(): ?int
    {
        return $this->calledItem;
    }

    /** The field whose item an item action was clicked in. */
    public function calledField(): ?string
    {
        return $this->calledField;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->state;
    }

    /**
     * @return list<string>
     */
    public function writtenPaths(): array
    {
        return array_values(array_unique($this->written));
    }

    private function assertAvailable(): void
    {
        if ($this->available) {
            return;
        }

        throw new LogicException(
            'This closure reads or writes form state, which needs a reactive form. '
            .'A form inside an Oriel Page is reactive automatically; a form assembled by hand calls '
            .'Form::reactive($url) with the URL that rebuilds its schema.'
        );
    }

    /**
     * True the first time this callback is asked about for the current state and false after, so a
     * cascade converges. The state hash is part of the key, as in v5: the same hook should run
     * again once the values it reads have moved.
     */
    public function shouldRun(Closure $callback): bool
    {
        $key = spl_object_id($callback).':'.md5((string) json_encode($this->state));

        if (isset($this->ran[$key])) {
            return false;
        }

        $this->ran[$key] = true;

        return true;
    }
}
