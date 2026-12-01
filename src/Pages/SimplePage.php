<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages;

use InvalidArgumentException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * v5's `SimplePage`: a page drawn without the shell, centred in a card under the brand and a
 * heading, as v5's simple layout draws its login page. It renders its own Inertia component
 * (`oriel.inertia.simple_page_component`, `OrielSimplePage` by default) so the host's layout
 * resolver can leave the shell out. Oriel owns no authentication: a login page is an application
 * page whose form posts to the application's own route (ADR-0171).
 */
abstract class SimplePage extends Page
{
    /** v5's `HasMaxWidth`: the card's width, before maxContentWidth, else v5's Large. */
    protected Width|string|null $maxWidth = null;

    protected Width|string|null $maxContentWidth = null;

    public function getMaxWidth(): Width|string|null
    {
        return $this->maxWidth;
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return $this->maxContentWidth;
    }

    /** v5's hook, false on a simple page and true on its Login: the page's form buttons share the card's width. */
    protected function hasFullWidthFormActions(): bool
    {
        return false;
    }

    public function getFormActionsAlignment(): Alignment|string
    {
        return Alignment::Start;
    }

    public function getHeading(): ?string
    {
        return $this->getTitle();
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    /** v5 draws the panel's logo above the heading; here the host's brand. */
    public function hasLogo(): bool
    {
        return true;
    }

    #[\Override]
    protected function inertiaComponent(): string
    {
        return self::configuredComponent('simple_page_component', 'OrielSimplePage');
    }

    #[\Override]
    protected function layoutProps(): array
    {
        $width = $this->getMaxWidth() ?? $this->getMaxContentWidth();
        $alignment = $this->getFormActionsAlignment();

        // Bounded, unlike v5's free class string: the renderer maps each token to a literal class.
        $width = $width instanceof Width || $width === null ? $width : (Width::tryFrom($width) ?? throw new InvalidArgumentException(sprintf('A simple page\'s width is a Width case or its value, not "%s".', $width)));
        $alignment = $alignment instanceof Alignment ? $alignment : (Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf('Form actions alignment is an Alignment case or its value, not "%s".', $alignment)));

        return array_filter([
            'heading' => $this->getHeading(),
            'subheading' => $this->getSubheading(),
            'hasLogo' => $this->hasLogo() ? null : false,
            'maxWidth' => $width?->value,
            'fullWidthFormActions' => $this->hasFullWidthFormActions() ? true : null,
            'formActionsAlignment' => $alignment === Alignment::Start ? null : $alignment->value,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
