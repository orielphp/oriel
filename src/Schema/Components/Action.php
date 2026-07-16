<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;

/**
 * A button node (ADR-0008). It declares one of two mutually exclusive
 * behaviours: url() navigation or action() effectful POST. Its effects reuse
 * the notification channel and a redirect (ADR-0007), so the node carries no
 * effects payload of its own.
 */
final class Action extends Component
{
    use HasLabel;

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
        $action = self::instantiate();

        if ($label !== null) {
            $action->label($label);
        }

        $action->configure();

        return $action;
    }

    /**
     * Navigation: the button performs a GET to this url. Mutually exclusive
     * with action(); setting both is author misuse and fails fast, in the
     * same spirit as the slot, key, and cycle guards.
     */
    public function url(string|Closure $url): static
    {
        $this->guardExclusive('action');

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
    public function action(string|Closure $url): static
    {
        $this->guardExclusive('url');

        return $this->prop('action', $url);
    }

    /**
     * Guards the url()/action() exclusivity: an action carries exactly one
     * behaviour, so setting the second when the first is present is author
     * misuse and fails fast.
     */
    private function guardExclusive(string $conflicting): void
    {
        if ($this->hasProp($conflicting)) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }
    }

    /**
     * "post" is the wire default, so only a non-default verb is emitted.
     * Mirrors Form::method().
     */
    public function method(string $method): static
    {
        return $this->propUnless('method', $method, 'post');
    }

    /**
     * A Filament color name. "primary" is the default action color and renders
     * the default button variant, so it is omitted, the same canonical rule
     * that omits a "post" method.
     */
    public function color(string $color): static
    {
        return $this->propUnless('color', $color, 'primary');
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
     * The confirm object is emitted only when confirmation is required, carrying
     * the author's modal overrides and always a JSON object so its presence
     * carries the requirement. Its heading and submit and cancel labels are
     * completed at serialization with localized defaults (ADR-0014), so a bare
     * confirmation is no longer {} but the three translated defaults; the
     * optional description stays minimized when unset.
     */
    private function syncConfirm(): static
    {
        return $this->requiresConfirmation ? $this->prop('confirm', (object) $this->modal) : $this;
    }

    /**
     * When confirmation is required, the confirm object's heading and its
     * submit and cancel labels are node owned translatable defaults (ADR-0014):
     * always present, resolved to the author's modal override when set and to
     * the localized default otherwise. The author's optional description is left
     * as it is; the screen-reader-only fallback used when no description is set
     * stays a renderer literal, recorded as a v1 localization limitation.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (array_key_exists('confirm', $props)) {
            /** @var array<string, string> $confirm */
            $confirm = (array) $props['confirm'];
            $confirm['heading'] ??= $this->chrome('actions.confirm_heading');
            $confirm['submitLabel'] ??= $this->chrome('actions.confirm_submit');
            $confirm['cancelLabel'] ??= $this->chrome('actions.confirm_cancel');
            $props['confirm'] = (object) $confirm;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'action';
    }
}
