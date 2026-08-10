<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The toolbar surface both editor fields share (ADR-0057), under Filament's own
 * name for it.
 *
 * WHY IT IS A TRAIT NOW. ADR-0056 wrote this machinery into MarkdownEditor because
 * there was one editor. v5 has had it factored out the whole time
 * (`Filament\Forms\Components\Concerns\InteractsWithToolbarButtons`, used by both
 * `MarkdownEditor` and `RichEditor`, verified at v5.7.6), and the parity row for
 * RichEditor named that sharing as the shape to follow. Adding a second editor is
 * what made the duplication real, so the extraction happened here rather than
 * being deferred into a second copy of five methods and three guards.
 *
 * WHAT THE USING CLASS OWNS: its vocabulary, its default groups, and the noun its
 * error messages use. Everything about applying modifications in v5's order, and
 * refusing a name outside the vocabulary, lives here.
 *
 * The refusals are Oriel's rather than v5's. v5 logs a console error and silently
 * drops an unknown button, which leaves the reader with a quietly missing control;
 * the project doctrine says to fix that rather than mirror it. The ordering
 * refusal (a modification against a Closure-valued toolbar) IS v5's, message and
 * all, because that one is a genuine authoring error rather than an inert control.
 */
trait InteractsWithToolbarButtons
{
    /** @var list<list<string>>|Closure|null */
    private array|Closure|null $toolbarButtons = null;

    private bool $disableAllToolbarButtons = false;

    /** @var list<string> */
    private array $disabledToolbarButtons = [];

    /** @var list<string> */
    private array $enabledToolbarButtons = [];

    /**
     * The toolbar, as v5's grouped list of lists: the grouping is what draws the
     * separators, so it is structure rather than presentation and it travels.
     * Filament's own name and its `array|Closure|null` signature.
     *
     * @param  list<list<string>>|Closure|null  $buttons
     */
    public function toolbarButtons(array|Closure|null $buttons): static
    {
        if (is_array($buttons)) {
            $this->guardButtonGroups($buttons, 'toolbarButtons');
        }

        $this->toolbarButtons = $buttons;
        $this->disabledToolbarButtons = [];
        $this->enabledToolbarButtons = [];

        return $this;
    }

    /** Filament's name. Leaves the editing surface with no toolbar at all. */
    public function disableAllToolbarButtons(bool $condition = true): static
    {
        $this->disableAllToolbarButtons = $condition;

        return $this;
    }

    /**
     * Filament's name: removes buttons from whatever the current set is.
     *
     * @param  list<string>  $buttons
     */
    public function disableToolbarButtons(array $buttons = []): static
    {
        $this->guardModifiable('disableToolbarButtons');
        $this->guardButtonNames($buttons, 'disableToolbarButtons');

        $this->disabledToolbarButtons = [...$this->disabledToolbarButtons, ...$buttons];

        return $this;
    }

    /**
     * Filament's name: puts buttons back that a `disableToolbarButtons()` or a
     * `disableAllToolbarButtons()` had removed.
     *
     * @param  list<string>  $buttons
     */
    public function enableToolbarButtons(array $buttons = []): static
    {
        $this->guardModifiable('enableToolbarButtons');
        $this->guardButtonNames($buttons, 'enableToolbarButtons');

        $this->enabledToolbarButtons = [...$this->enabledToolbarButtons, ...$buttons];

        return $this;
    }

    /** Whether the resolved toolbar carries a given button. Filament's name. */
    public function hasToolbarButton(string $button): bool
    {
        foreach ($this->resolveToolbarButtons() as $group) {
            if (in_array($button, $group, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The toolbar after every modification, in v5's order: the declared (or
     * default) set, then disableAll, then the removals, then the restorations.
     * Emptied groups collapse so a separator never draws around nothing.
     *
     * @return list<list<string>>
     */
    protected function resolveToolbarButtons(): array
    {
        $declared = $this->evaluate($this->toolbarButtons);

        $groups = $this->disableAllToolbarButtons
            ? []
            : $this->normalizeGroups(is_array($declared) ? $declared : $this->defaultToolbarButtons());

        $resolved = [];

        foreach ($groups as $group) {
            $kept = array_values(array_filter(
                $group,
                fn (string $button): bool => ! in_array($button, $this->disabledToolbarButtons, true),
            ));

            if ($kept !== []) {
                $resolved[] = $kept;
            }
        }

        // Restorations land in a group of their own, because a button that was
        // removed has no group left to go back to.
        $present = array_merge(...($resolved === [] ? [[]] : $resolved));

        $restored = array_values(array_filter(
            $this->enabledToolbarButtons,
            static fn (string $button): bool => ! in_array($button, $present, true),
        ));

        if ($restored !== []) {
            $resolved[] = $restored;
        }

        return $resolved;
    }

    /**
     * One accessible name per button that this field's toolbar actually carries.
     * Scoped to the resolved set rather than to the whole vocabulary, so an editor
     * with three buttons ships three names instead of the full list.
     *
     * @return array<string, string>
     */
    protected function buttonTranslations(): array
    {
        $labels = [];

        foreach ($this->resolveToolbarButtons() as $group) {
            foreach ($group as $button) {
                $labels[$button] = $this->chrome($this->toolbarTranslationKey($button));
            }
        }

        return $labels;
    }

    /**
     * A closure-returned toolbar has not been through the construction guard, so
     * it is validated here on the way out rather than trusted.
     *
     * @param  array<array-key, mixed>  $groups
     * @return list<list<string>>
     */
    private function normalizeGroups(array $groups): array
    {
        $this->guardButtonGroups($groups, 'toolbarButtons');

        $normalized = [];

        foreach ($groups as $group) {
            /** @var array<array-key, string> $group */
            $normalized[] = array_values($group);
        }

        return $normalized;
    }

    /**
     * @param  array<array-key, mixed>  $groups
     */
    private function guardButtonGroups(array $groups, string $setter): void
    {
        foreach ($groups as $group) {
            if (! is_array($group)) {
                throw new InvalidArgumentException(sprintf('%s() on the %s "%s" takes a list of GROUPS, each of them a list of button names, because the grouping is what draws the toolbar separators.', $setter, $this->toolbarNoun(), $this->stateKey()));
            }

            $this->guardButtonNames($group, $setter);
        }
    }

    /**
     * @param  array<array-key, mixed>  $buttons
     */
    private function guardButtonNames(array $buttons, string $setter): void
    {
        $vocabulary = $this->toolbarVocabulary();

        foreach ($buttons as $button) {
            if (! is_string($button) || ! in_array($button, $vocabulary, true)) {
                throw new InvalidArgumentException(sprintf('%s() on the %s "%s" names "%s", which is not one of the toolbar buttons [%s].', $setter, $this->toolbarNoun(), $this->stateKey(), is_string($button) ? $button : get_debug_type($button), implode(', ', $vocabulary)));
            }
        }
    }

    private function guardModifiable(string $setter): void
    {
        if ($this->toolbarButtons instanceof Closure) {
            throw new InvalidArgumentException(sprintf('You cannot use %s() when the toolbar buttons are returned from a closure: the modification has nothing to apply to until that closure resolves. Leave the buttons out of what the closure returns instead.', $setter));
        }
    }

    private function stateKey(): string
    {
        $name = $this->propValue('name');

        return is_string($name) ? $name : '';
    }

    /**
     * Every button name this field renders. A name outside it is refused.
     *
     * @return list<string>
     */
    abstract protected function toolbarVocabulary(): array;

    /**
     * The toolbar this field ships with when the author declares none.
     *
     * @return list<list<string>>
     */
    abstract protected function defaultToolbarButtons(): array;

    /** The translation key for one button's accessible name. */
    abstract protected function toolbarTranslationKey(string $button): string;

    /** How an error message names this field ("markdown editor", "rich editor"). */
    abstract protected function toolbarNoun(): string;
}
