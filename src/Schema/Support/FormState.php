<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Support\Arr;
use LogicException;

/**
 * The submitted form state a reactive serialization pass evaluates against
 * (ADR-0048 D1, mechanism A).
 *
 * This is the one object that makes `visible(fn (Get $get) => ...)` mean
 * something. ADR-0017 resolved every closure with an EMPTY named bag, because
 * there was no state to put in one: a schema was built once per visit from
 * nothing but the record. A reactive re-evaluation posts the form's current
 * state, and this holds it for the duration of that one serialization pass.
 *
 * State keys are FLAT AND DOTTED, matching the renderer exactly: the client
 * holds `fields["items.0.title"]` as a literal top-level key on Inertia's form
 * object rather than a nested object, so `$get('items.2.type')` is a plain key
 * lookup on the way in and needs no addressing concept of its own (D4). Arr's
 * dotted access is the fallback for the nested shape a hand-written test or a
 * host that nests its payload may hand over, so both read identically.
 *
 * Mutability is deliberate and narrow. `$set` inside an `afterStateUpdated`
 * closure writes here, and the props serialized afterwards read what it wrote,
 * which is the entire mechanism by which a server-side hook reaches the client.
 */
final class FormState
{
    /** @var array<string, mixed> */
    private array $state;

    /**
     * The paths $set has written, in write order. The renderer needs to know
     * which values it should overwrite in a live form rather than treating the
     * whole patch as authoritative, because the reader may have typed into
     * another field while the request was in flight.
     *
     * @var list<string>
     */
    private array $written = [];

    /**
     * v5's guard against one hook re-running on state it has already seen
     * (`spl_object_id($callback) . md5(json_encode($state))`), ported as-is.
     * With `$shouldCallUpdatedHooks` defaulting to false a cascade is opt-in,
     * so this is the second line rather than the first: it bounds a cascade an
     * author DID ask for, where two hooks setting each other would otherwise
     * recurse until the stack ran out.
     *
     * @var array<string, true>
     */
    private array $ran = [];

    private bool $available = true;

    /**
     * @param  array<string, mixed>  $state
     */
    private function __construct(array $state, private readonly ?string $updatedPath = null)
    {
        $this->state = $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function make(array $state = [], ?string $updatedPath = null): self
    {
        return new self($state, $updatedPath === '' ? null : $updatedPath);
    }

    /**
     * The state of a form that has none: one whose reads REFUSE rather than
     * answer null.
     *
     * A form assembled outside a Page has nowhere to re-evaluate against, so a
     * `visible(fn (Get $get) => $get('type') === 'company')` on one can never be
     * recomputed. Answering null would make that field silently invisible for the
     * life of the page, which is the worst of the three possible behaviours: it
     * looks like a working condition. Throwing names the missing piece at the
     * moment the closure runs.
     */
    public static function unavailable(): self
    {
        $state = new self([]);
        $state->available = false;

        return $state;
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

        // Written flat, matching the shape the renderer holds and the shape
        // get() reads first, so a $set is visible to a later $get in the same
        // pass without depending on Arr's nested interpretation of the key.
        $this->state[$path] = $value;
        $this->written[] = $path;
    }

    /**
     * The state path whose change triggered this pass, or null when the pass is
     * an ordinary first render. Only the field at this path fires its
     * `afterStateUpdated` hooks, which is what stops a re-evaluation from
     * replaying every hook on the form.
     */
    /**
     * Adds the entries whose paths the posted state does not carry, leaving
     * every posted value as it was (ADR-0103). A path is carried when it is
     * posted itself or its root is: a repeater posts its rows under its own
     * name, and a flat seed path beside them would be read first by get(), so
     * the seed would answer every row condition (the review's F1).
     *
     * @param  array<string, mixed>  $values
     */
    public function fillAbsent(array $values): void
    {
        foreach ($values as $path => $value) {
            $path = (string) $path;

            if (array_key_exists($path, $this->state) || array_key_exists(explode('.', $path)[0], $this->state)) {
                continue;
            }

            $this->state[$path] = $value;
        }
    }

    public function updatedPath(): ?string
    {
        return $this->updatedPath;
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
     * True the first time this callback is asked about for the current state,
     * false every time after, so a cascade converges. The state hash is part of
     * the key exactly as v5 does it: the same hook SHOULD run again once the
     * values it reads have moved.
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
