<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

use Closure;
use InvalidArgumentException;

/**
 * The toolbar surface both editors share, v5's InteractsWithToolbarButtons. The using class
 * supplies its vocabulary, default groups and error noun. An unknown button is refused, where v5
 * logs and drops it; a modification against a closure toolbar is refused as in v5.
 */
trait InteractsWithToolbarButtons
{
    /** @var list<list<string>>|Closure|null */
    private array|Closure|null $toolbarButtons = null;

    private bool|Closure $disableAllToolbarButtons = false;

    /** @var list<string> */
    private array $disabledToolbarButtons = [];

    /** @var list<string> */
    private array $enabledToolbarButtons = [];

    /**
     * v5's grouped list of lists: the grouping draws the separators, so it travels.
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

    public function disableAllToolbarButtons(bool|Closure $condition = true): static
    {
        $this->disableAllToolbarButtons = $condition;

        return $this;
    }

    /**
     * Removes buttons from the current set.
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
     * Restores buttons a disable call removed.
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
     * v5's order: the declared or default set, then disableAll, removals, restorations. Emptied
     * groups collapse so no separator draws around nothing.
     *
     * @return list<list<string>>
     */
    protected function resolveToolbarButtons(): array
    {
        $declared = $this->evaluate($this->toolbarButtons);

        $groups = $this->evaluate($this->disableAllToolbarButtons) === true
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

        // Restorations get their own group: a removed button has no group left.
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
     * Names only for the buttons this toolbar carries, not the whole vocabulary.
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
     * A closure toolbar skipped the construction guard, so it is validated here.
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
