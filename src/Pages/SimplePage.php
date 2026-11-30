<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages;

use Oriel\Oriel\Page;

/**
 * v5's `SimplePage`: a page drawn without the shell, centred in a card under the brand and a
 * heading, as v5's simple layout draws its login page. It renders its own Inertia component
 * (`oriel.inertia.simple_page_component`, `OrielSimplePage` by default) so the host's layout
 * resolver can leave the shell out. Oriel owns no authentication: a login page is an application
 * page whose form posts to the application's own route (ADR-0171).
 */
abstract class SimplePage extends Page
{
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
        return array_filter([
            'heading' => $this->getHeading(),
            'subheading' => $this->getSubheading(),
            'hasLogo' => $this->hasLogo() ? null : false,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
