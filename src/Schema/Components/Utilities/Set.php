<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Utilities;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;

/**
 * Writes another field's value from inside an `afterStateUpdated` closure
 * (ADR-0048 D4).
 *
 * Named and shaped after Filament v5's `Filament\Schemas\Components\Utilities\Set`
 * (verified at v5.7.4). The write lands in the {@see FormState} this pass is
 * evaluating against, so the props serialized after the hook runs carry what the
 * hook wrote; that is the whole channel by which server-side logic reaches the
 * client under mechanism A.
 *
 * THE LOOP GUARD IS v5's, ported exactly: `$shouldCallUpdatedHooks` defaults to
 * FALSE, so `$set('other', ...)` does not fire the other field's own
 * `afterStateUpdated`. That default IS the guard rather than a separate
 * mechanism, and it is why the common case cannot loop at all. An author who
 * opts a cascade in is bounded by {@see FormState::shouldRun()}, which refuses
 * to run one callback twice against state it has already seen, so two hooks
 * setting each other converge instead of exhausting the stack.
 *
 * `$isAbsolute` IS ported, and {@see Get} records why the first reading of this
 * record was wrong to dismiss it: a path is relative to the calling component's
 * container by default, which is what lets a hook inside a repeater row write to
 * its own row.
 */
final readonly class Set
{
    /**
     * @param  Closure(string): ?Field  $fieldAt  Resolves a state path to the field that owns it, for the cascade.
     */
    public function __construct(
        private FormState $state,
        private Closure $fieldAt,
        private string $prefix = '',
    ) {}

    public function __invoke(string $path, mixed $state, bool $isAbsolute = false, bool $shouldCallUpdatedHooks = false): mixed
    {
        $resolved = StatePath::resolve($this->prefix, $path, $isAbsolute);

        $value = $state instanceof Closure ? $state($this->state->get($resolved)) : $state;

        $this->state->set($resolved, $value);

        if ($shouldCallUpdatedHooks) {
            ($this->fieldAt)($resolved)?->callAfterStateUpdated($this->state);
        }

        return $value;
    }
}
