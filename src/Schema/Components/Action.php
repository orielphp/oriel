<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;

/**
 * A button node (ADR-0008). It declares one of two mutually exclusive
 * behaviours: url() navigation or action() effectful POST. Its effects reuse
 * the notification channel and a redirect (ADR-0007), so the node carries no
 * effects payload of its own.
 */
final class Action extends Component
{
    /** @var array<string, string> */
    private array $modal = [];

    private bool $requiresConfirmation = false;

    /**
     * The label is the visible button text and comes first, following Heading
     * and Badge where the make() argument is display content, not a separate
     * identifier.
     */
    public static function make(?string $label = null): static
    {
        $action = parent::make();

        return $label === null ? $action : $action->label($label);
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    /**
     * Navigation: the button performs a GET to this url. Mutually exclusive
     * with action(); setting both is author misuse and fails fast, in the
     * same spirit as the slot, key, and cycle guards.
     */
    public function url(string $url): static
    {
        if ($this->hasProp('action')) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }

        return $this->prop('url', $url);
    }

    /**
     * Opt-in: a url action opens in a new tab. Omitted when false per
     * canonical form.
     */
    public function openUrlInNewTab(bool $condition = true): static
    {
        return $condition ? $this->prop('urlInNewTab', true) : $this;
    }

    /**
     * The effectful path: the button posts to this url and the server route
     * does the work. Mutually exclusive with url(); setting both is author
     * misuse and fails fast. Mirrors Form::action().
     */
    public function action(string $url): static
    {
        if ($this->hasProp('url')) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }

        return $this->prop('action', $url);
    }

    /**
     * "post" is the wire default, so only a non-default verb is emitted.
     * Mirrors Form::method().
     */
    public function method(string $method): static
    {
        return $method === 'post' ? $this : $this->prop('method', $method);
    }

    /**
     * A Filament color name. "primary" is the default action color and renders
     * the default button variant, so it is omitted, the same canonical rule
     * that omits a "post" method.
     */
    public function color(string $color): static
    {
        return $color === 'primary' ? $this : $this->prop('color', $color);
    }

    /**
     * A disabled action is the non-default; emitted only when true.
     */
    public function disabled(bool $condition = true): static
    {
        return $condition ? $this->prop('disabled', true) : $this;
    }

    /**
     * Opt-in confirmation gate. On the wire, confirmation is the nested
     * "confirm" object whose presence is the requirement.
     */
    public function requiresConfirmation(bool $condition = true): static
    {
        $this->requiresConfirmation = $condition;

        return $this->syncConfirm();
    }

    public function modalHeading(string $heading): static
    {
        return $this->setModal('heading', $heading);
    }

    public function modalDescription(string $description): static
    {
        return $this->setModal('description', $description);
    }

    public function modalSubmitActionLabel(string $label): static
    {
        return $this->setModal('submitLabel', $label);
    }

    public function modalCancelActionLabel(string $label): static
    {
        return $this->setModal('cancelLabel', $label);
    }

    private function setModal(string $key, string $value): static
    {
        $this->modal[$key] = $value;

        return $this->syncConfirm();
    }

    /**
     * The confirm object is emitted only when confirmation is required. It
     * carries the author's modal overrides and is always a JSON object, so a
     * bare confirmation serializes as {} and its presence still carries the
     * requirement. The renderer fills any absent field with a default.
     */
    private function syncConfirm(): static
    {
        return $this->requiresConfirmation ? $this->prop('confirm', (object) $this->modal) : $this;
    }

    protected function type(): string
    {
        return 'action';
    }
}
