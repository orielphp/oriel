<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Utilities;

use Closure;
use Oriel\Oriel\Schema\Components\Fields\Field;
use Oriel\Oriel\Schema\Contracts\OwnsSubtreeState;
use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;

/**
 * v5's Set: writes into the {@see FormState} this pass evaluates, so the props serialized after
 * the hook carry it. As in v5, `$shouldCallUpdatedHooks` defaults to false, so `$set()` does not
 * fire the other field's hooks and cannot loop; an opted-in cascade is bounded by
 * {@see FormState::shouldRun()}. Paths are relative by default, as {@see Get} explains, so a hook
 * in a repeater row writes to its own row.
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

            // v5's callAfterStateUpdated() bubbles to the parent component: an item field's
            // repeater or builder runs its hooks after the field's.
            if (preg_match('/^(.+?)\.\d+\./', $resolved, $match) === 1 && ($owner = ($this->fieldAt)($match[1])) instanceof OwnsSubtreeState) {
                $owner->callAfterStateUpdated($this->state);
            }
        }

        return $value;
    }
}
