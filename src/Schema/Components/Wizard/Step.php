<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Wizard;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * One step of a Wizard (ADR-0041 W1), mirroring the verified Filament v5
 * `Schemas\Components\Wizard\Step`: a required label, its own child schema, its
 * own column grid, and the three decorations (`description`, `icon`,
 * `completedIcon`).
 *
 * Identity is the ADR-0002 node key, derived from the label exactly as Tab's is,
 * and for the same two reasons: the renderer needs a stable value to activate a
 * step by and to write into the query string, and a positional index would break
 * the moment a visible() condition removed a step.
 *
 * `hiddenLabel()` is the SHARED concern's, restored here by ADR-0094 after a
 * refusal that misread what the word means. It was declined on the ground that
 * the progress list's label is the step's only accessible name, which is true,
 * and which v5 does not contradict: `Wizard.php:484` at v5.8.4 keeps the label
 * text inside the step's button and puts `fi-sr-only` on its span, so the
 * accessible name survives and only the pixels go. Tab's and Tabs' refusals
 * stand for the opposite reason, verified in the same pass: nothing in v5 reads
 * `isLabelHidden()` on either, so there the flag is inert.
 *
 * v5's `beforeValidation()` / `afterValidation()` hooks are deliberately absent.
 * They are Livewire lifecycle callbacks that run inside `Wizard::nextStep()`, on
 * a server that is holding the component instance; Oriel's step gate is a
 * stateless Precognition round trip to the FormRequest, so there is no request
 * in which such a closure could run (ADR-0041 P1). Recorded rather than filed:
 * this is a seam Oriel does not own, not a feature it has not got to.
 */
final class Step extends Component
{
    use HasColumns;
    use HasLabel;

    /**
     * The label is required, mirroring v5's `Step::make(string $label)`. It is
     * optional in the signature only to stay compatible with the base make(),
     * and a missing one fails fast, because the label is both the step's visible
     * name in the progress list and the source of its node key.
     */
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

    /**
     * A sentence under the step's label in the progress list. Filament's own
     * `description()`, and like it, purely presentational.
     */
    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    /**
     * A lucide icon name in the step's progress marker. Resolved by the curated
     * renderer-side registry (ADR-0024), which warns and skips an unknown name
     * under the ADR-0002 tolerant runtime, so the name passes through unchecked
     * here exactly as Tab's does.
     */
    public function icon(string $icon): static
    {
        return $this->prop('icon', $icon);
    }

    /**
     * The icon the marker swaps to once the reader has passed this step. v5's
     * default is a check, which the renderer supplies, so this is emitted only
     * when the author names a different one.
     */
    public function completedIcon(string $icon): static
    {
        return $this->prop('completedIcon', $icon);
    }

    /**
     * The default node key: a slug of the label, the same derivation Tab uses
     * and the same one v5's `Step::setUp()` applies. Hierarchy-internal, called
     * by Wizard when it registers its children.
     */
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

    protected function columnsWireDefault(): int
    {
        return 2;
    }

    protected function type(): string
    {
        return 'step';
    }
}
