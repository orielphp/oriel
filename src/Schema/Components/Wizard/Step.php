<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Wizard;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Concerns\InheritsColumns;
use Oriel\Oriel\Schema\Contracts\DefersLoading;

/**
 * A required label, its own schema and grid (one column, or the Wizard's), and description,
 * icon and completedIcon. Its node key comes from the label, as Tab's does. hiddenLabel() keeps
 * the label as the button's accessible name and hides only the pixels, as in v5. There are no
 * beforeValidation()/afterValidation() hooks: the gate is a stateless Precognition request.
 * deferLoading() is v5's `Schema::deferLoading()` on the step's child schema: the step keeps
 * its label, icon and key and sends its fields when it is named.
 */
final class Step extends Component implements DefersLoading
{
    use CanBeDisabled;
    use CanDeferLoading;
    use HasInlineLabel;
    use HasLabel;
    use InheritsColumns;

    /**
     * Required, as in v5; nullable only for the base signature. It names the step and derives its
     * key.
     */
    #[\Override]
    public static function make(?string $label = null): static
    {
        if ($label === null || $label === '') {
            throw new InvalidArgumentException('A wizard step requires a non-empty label: it names the step in the progress list and derives the step\'s node key.');
        }

        $step = self::instantiate();
        $step->label($label);
        $step->configure();

        return $step;
    }

    /** Presentational, as in v5. */
    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    /** Resolved by the renderer's registry, which warns and skips an unknown name. */
    public function icon(string $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /**
     * The default is a check, as in v5, supplied by the renderer, so only a different icon travels.
     */
    public function completedIcon(string $icon): static
    {
        return $this->prop('completedIcon', $icon);
    }

    /** A slug of the label, as Tab and v5's setUp() derive it. Called by Wizard. */
    public function defaultKeyFromLabel(): static
    {
        if ($this->hasKey()) {
            return $this;
        }

        $label = $this->propValue('label');

        if (! is_string($label) || $label === '') {
            return $this;
        }

        $slug = Str::slug(Str::transliterate($label, strict: true));

        return $slug === '' ? $this : $this->key($slug);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        return $this->withInheritedColumns(parent::resolveProps());
    }

    #[\Override]
    protected function type(): string
    {
        return 'step';
    }
}
