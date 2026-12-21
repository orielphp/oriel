<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\CanBeCollapsed;
use Oriel\Oriel\Schema\Concerns\CanBeCompact;
use Oriel\Oriel\Schema\Concerns\CanBeContained;
use Oriel\Oriel\Schema\Concerns\CanBeDisabled;
use Oriel\Oriel\Schema\Concerns\CanDeferLoading;
use Oriel\Oriel\Schema\Concerns\CanReceiveExtraAttributes;
use Oriel\Oriel\Schema\Concerns\EntanglesStateWithSingularRelationship;
use Oriel\Oriel\Schema\Concerns\HasColumns;
use Oriel\Oriel\Schema\Concerns\HasContainerIcon;
use Oriel\Oriel\Schema\Concerns\HasInlineLabel;
use Oriel\Oriel\Schema\Contracts\CanEntangleWithSingularRelationships;
use Oriel\Oriel\Schema\Contracts\DefersLoading;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Support\FlexVocabulary;

/**
 * A bordered surface with an optional heading, description, column grid and client-only
 * collapse.
 */
final class Section extends Component implements CanEntangleWithSingularRelationships, DefersLoading
{
    use CanBeCollapsed;
    use CanBeCompact;
    use CanBeContained;
    use CanBeDisabled;
    use CanDeferLoading {
        deferLoading as private declareLoadingDeferral;
    }
    use CanReceiveExtraAttributes;
    use EntanglesStateWithSingularRelationship;
    use HasColumns;
    use HasContainerIcon;
    use HasInlineLabel;

    /** @var list<Component> */
    private array $footerActions = [];

    private Alignment|string|Closure|null $footerActionsAlignment = null;

    #[\Override]
    public static function make(?string $heading = null): static
    {
        $section = self::instantiate();

        if ($heading !== null) {
            $section->heading($heading);
        }

        $section->configure();

        return $section;
    }

    public function heading(string|Closure $heading): static
    {
        $this->prop('heading', $heading);

        return $this->keyDeferredFromHeading();
    }

    /**
     * Declares the deferral, and keys the section from its heading when it has no key() of its own,
     * as in v5, since the renderer asks for the content by that key and so it has to reach the
     * wire. An explicit key() always wins, and a closure heading derives nothing.
     */
    public function deferLoading(bool|Closure $condition = true): static
    {
        $this->declareLoadingDeferral($condition);

        return $this->keyDeferredFromHeading();
    }

    private function keyDeferredFromHeading(): static
    {
        $heading = $this->propValue('heading');

        if (! $this->declaresLoadingDeferral() || $this->hasKey() || ! is_string($heading)) {
            return $this;
        }

        $slug = Str::slug(Str::transliterate($heading, strict: true));

        return $slug === '' ? $this : $this->key($slug);
    }

    public function description(string|Closure $description): static
    {
        return $this->prop('description', $description);
    }

    /**
     * Implies collapsible. Stored in localStorage, as in v5; identity is the node key, else the
     * heading, hashed with the page path in the renderer.
     */
    public function persistCollapsed(bool|Closure $condition = true): static
    {
        if ($condition === false) {
            return $this;
        }

        return $this->collapsible()->propUnlessResolved('persistCollapsed', $condition, false);
    }

    public function secondary(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('secondary', $condition, false);
    }

    /** The renderer moves the padding onto each child so a divider spans the full width. */
    public function divided(bool|Closure $condition = true): static
    {
        return $this->propUnlessResolved('divided', $condition, false);
    }

    /**
     * headerActions() writes this same slot, as in v5; the last call wins.
     *
     * @param  array<Component>  $components
     */
    public function afterHeader(array $components): static
    {
        return $this->slot('after-header', $components);
    }

    /**
     * v5's other name for afterHeader().
     *
     * @param  array<Component>  $components
     */
    public function headerActions(array $components): static
    {
        return $this->afterHeader($components);
    }

    /**
     * @param  array<Component>  $components
     */
    public function footer(array $components): static
    {
        return $this->slot('footer', $components);
    }

    /**
     * The actions as an {@see Actions} row in the footer, which footer() also writes, so the last
     * call wins. Repeated calls add to the row, as in v5.
     *
     * @param  array<Component>  $actions
     */
    public function footerActions(array $actions): static
    {
        $this->footerActions = [...$this->footerActions, ...array_values($actions)];

        if ($this->footerActions === []) {
            return $this;
        }

        return $this->footer([
            Actions::make($this->footerActions)->alignment(fn (): ?string => self::footerAlignment($this->evaluate($this->footerActionsAlignment))),
        ]);
    }

    /**
     * The flex alignment vocabulary, with Justify folded onto Between for this row, as in v5. Read
     * at serialization, so it may come before or after footerActions().
     */
    public function footerActionsAlignment(Alignment|string|Closure|null $alignment): static
    {
        if (! $alignment instanceof Closure && ($folded = self::footerAlignment($alignment)) !== null) {
            FlexVocabulary::normalizeAlignment($folded);
        }

        $this->footerActionsAlignment = $alignment;

        return $this;
    }

    private static function footerAlignment(mixed $alignment): ?string
    {
        $value = $alignment instanceof Alignment ? $alignment->value : $alignment;

        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException('A footerActionsAlignment() closure must resolve to an Alignment, a string or null.');
        }

        return $value === 'justify' ? 'between' : $value;
    }

    /**
     * Two columns from md up, stacked below; the section's columns() still governs the content
     * region alone.
     *
     * @param  array<Component>  $components
     */
    public function aside(array $components): static
    {
        return $this->slot('aside', $components);
    }

    /**
     * A collapsible section is named by its heading, which is the trigger's accessible name, so a
     * headingless one has nothing to name it by and the renderer would ignore the collapse.
     * Judged here, once the heading and the condition have both resolved, because either may be
     * declared after the other or be a closure.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        $collapses = ($props['collapsible'] ?? false) === true || ($props['collapsed'] ?? false) === true;
        $heading = $props['heading'] ?? null;

        if ($collapses && (! is_string($heading) || $heading === '')) {
            throw new InvalidArgumentException('A collapsible section needs a heading: the heading is the name of its collapse trigger, so without one collapsible(), collapsed() and persistCollapsed() do nothing. Give the section a heading, or drop the collapse.');
        }

        return $props;
    }

    #[\Override]
    protected function columnsWireDefault(): int
    {
        return 1;
    }

    #[\Override]
    protected function type(): string
    {
        return 'section';
    }
}
