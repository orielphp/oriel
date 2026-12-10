<?php

declare(strict_types=1);

namespace Oriel\Oriel\Pages;

use InvalidArgumentException;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Enums\Alignment;
use Oriel\Oriel\Schema\Enums\Width;
use Oriel\Oriel\Support\PanelsRenderHook;

/**
 * v5's `SimplePage`: a page drawn without the shell, centred in a card under the brand and a
 * heading, as v5's simple layout draws its login page. It renders its own Inertia component
 * (`oriel.inertia.simple_page_component`, `OrielSimplePage` by default) so the host's layout
 * resolver can leave the shell out. Oriel owns no authentication: a login page is an application
 * page whose form posts to the application's own route (ADR-0171).
 */
abstract class SimplePage extends Page
{
    /** v5's `BasePage::$formActionsAlignment`, set for every simple page by the static setters below. */
    public static Alignment|string $formActionsAlignment = Alignment::Start;

    /** v5's `HasTopbar`: the user menu above the card for a signed in reader, which the host draws. */
    protected bool $hasTopbar = true;

    /** v5's `HasMaxWidth`: the card's width, before maxContentWidth, else v5's Large. */
    protected Width|string|null $maxWidth = null;

    #[\Override]
    protected function startHook(): PanelsRenderHook
    {
        return PanelsRenderHook::SimplePageStart;
    }

    #[\Override]
    protected function endHook(): PanelsRenderHook
    {
        return PanelsRenderHook::SimplePageEnd;
    }

    public function getMaxWidth(): Width|string|null
    {
        return $this->maxWidth;
    }

    /** v5's hook, false on a simple page and true on its Login: the page's form buttons share the card's width. */
    protected function hasFullWidthFormActions(): bool
    {
        return false;
    }

    public function getFormActionsAlignment(): Alignment|string
    {
        return static::$formActionsAlignment;
    }

    public static function formActionsAlignment(Alignment|string $alignment): void
    {
        static::$formActionsAlignment = $alignment;
    }

    public static function alignFormActionsStart(): void
    {
        static::$formActionsAlignment = Alignment::Start;
    }

    public static function alignFormActionsCenter(): void
    {
        static::$formActionsAlignment = Alignment::Center;
    }

    public static function alignFormActionsEnd(): void
    {
        static::$formActionsAlignment = Alignment::End;
    }

    /** @deprecated v5's, use alignFormActionsStart() */
    public static function alignFormActionsLeft(): void
    {
        static::alignFormActionsStart();
    }

    /** @deprecated v5's, use alignFormActionsEnd() */
    public static function alignFormActionsRight(): void
    {
        static::alignFormActionsEnd();
    }

    public function hasTopbar(): bool
    {
        return $this->hasTopbar;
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

        // A Width token, else the class string v5's simple layout puts on its main.
        $width = is_string($width) ? Width::tryFrom($width) ?? $width : $width;
        $alignment = $alignment instanceof Alignment ? $alignment : (Alignment::tryFrom($alignment) ?? throw new InvalidArgumentException(sprintf('Form actions alignment is an Alignment case or its value, not "%s".', $alignment)));

        return array_filter([
            'heading' => $this->getHeading(),
            'subheading' => $this->getSubheading(),
            'hasLogo' => $this->hasLogo() ? null : false,
            'hasTopbar' => $this->hasTopbar() ? null : false,
            'maxWidth' => $width instanceof Width ? $width->value : $width,
            'fullWidthFormActions' => $this->hasFullWidthFormActions() ? true : null,
            'formActionsAlignment' => $alignment === Alignment::Start ? null : $alignment->value,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
