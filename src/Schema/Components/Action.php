<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Concerns\HasLabel;
use Oriel\Oriel\Schema\Enums\Width;

/**
 * A button node (ADR-0008, ADR-0018). On click it either navigates with url()
 * or submits with action(), and those two stay mutually exclusive. An action()
 * button additionally opens a modal when it declares a confirmation
 * (requiresConfirmation()) or an inline form (schema()), following Filament,
 * where schema() defines the form and action() is the submit target. Modal
 * chrome, its heading, description, and width, is unified under one "modal"
 * prop whether the modal is a confirmation or a form (ADR-0018 D8); "confirm"
 * is then a marker selecting the confirmation treatment.
 */
final class Action extends Component
{
    use HasLabel;

    /** @var array<string, string> */
    private array $modal = [];

    private bool $requiresConfirmation = false;

    private bool $hasForm = false;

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
     * with action(), and with a modal form, since a form submits through
     * action() rather than navigating.
     */
    public function url(string|Closure $url): static
    {
        $this->guardExclusive('action');

        if ($this->hasForm) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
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
     * does the work. Mutually exclusive with url(). When the action also
     * declares a schema(), this is the route its modal form submits to.
     */
    public function action(string|Closure $url): static
    {
        $this->guardExclusive('url');

        return $this->prop('action', $url);
    }

    /**
     * An inline modal form, following Filament: the schema is the form and
     * action() is where it submits, so the two coexist. A form submits through
     * action(), so it forbids url(), and an action opens either a confirmation
     * or a form in v1, not both. The fields serialize as the node's children,
     * through the ordinary pipeline, so field visibility and closures resolve
     * exactly as they do anywhere else.
     *
     * @param  array<Component>  $components
     */
    public function schema(array $components): static
    {
        if ($this->hasProp('url')) {
            throw new InvalidArgumentException('An action with a modal form submits through action(), so it cannot also navigate with url().');
        }

        if ($this->requiresConfirmation) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->hasForm = $components !== [];

        return parent::schema($components);
    }

    /**
     * Guards the url()/action() exclusivity: an action carries exactly one
     * click behaviour, so setting the second when the first is present is
     * author misuse and fails fast.
     */
    private function guardExclusive(string $conflicting): void
    {
        if ($this->hasProp($conflicting)) {
            throw new InvalidArgumentException('An action declares either url() or action(), never both.');
        }
    }

    /**
     * "post" is the wire default, so only a non-default verb is emitted. For a
     * modal form this is the verb it submits with. Mirrors Form::method().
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
     * Opt-in confirmation gate. On the wire the modal chrome travels in the
     * "modal" prop and "confirm" is the marker whose presence requires
     * confirmation (ADR-0018 D8). An action opens either a confirmation or a
     * form modal in v1, not both.
     */
    public function requiresConfirmation(bool $condition = true): static
    {
        if ($condition && $this->hasForm) {
            throw new InvalidArgumentException('An action opens either a confirmation or a form modal, not both.');
        }

        $this->requiresConfirmation = $condition;

        return $this;
    }

    public function modalHeading(string $heading): static
    {
        return $this->setModal('heading', $heading);
    }

    public function modalDescription(string $description): static
    {
        return $this->setModal('description', $description);
    }

    public function modalWidth(Width $width): static
    {
        return $this->setModal('width', $width->value);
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

        return $this;
    }

    /**
     * Assembles the modal chrome and the confirm marker (ADR-0018 D8). The
     * "modal" prop is emitted whenever the action opens a modal that carries
     * chrome. For a confirmation its heading and its submit and cancel labels
     * are node owned translatable defaults (ADR-0014), always present and
     * resolved to the author's override when set; a form modal carries only the
     * chrome the author set and defaults its heading to the button label in the
     * renderer. "confirm" is a bare marker. A form modal declares the action()
     * it submits to.
     *
     * @return array<string, mixed>
     */
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if ($this->hasForm && ! array_key_exists('action', $props)) {
            throw new InvalidArgumentException('An action with a modal form declares the action() it submits to.');
        }

        $chrome = $this->modal;

        if ($this->requiresConfirmation) {
            $chrome['heading'] ??= $this->chrome('actions.confirm_heading');
            $chrome['submitLabel'] ??= $this->chrome('actions.confirm_submit');
            $chrome['cancelLabel'] ??= $this->chrome('actions.confirm_cancel');
        }

        if ($chrome !== []) {
            $props['modal'] = (object) $chrome;
        }

        if ($this->requiresConfirmation) {
            $props['confirm'] = true;
        }

        return $props;
    }

    protected function type(): string
    {
        return 'action';
    }
}
