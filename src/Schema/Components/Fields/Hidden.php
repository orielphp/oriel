<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields;

use Closure;
use InvalidArgumentException;

/**
 * No rendered control: the value rides, dehydrates and validates like any field, but no wrapper is
 * drawn. Every setter that dresses the field frame (label, helper text, hint, the content slots,
 * the wrapper attributes) is refused.
 */
final class Hidden extends Field
{
    /** The value the field submits; an empty string is omitted. */
    public function default(string|int|float|bool|Closure $default): static
    {
        return $this->propUnlessResolved('default', $default, '');
    }

    #[\Override]
    protected function fillDefault(mixed $value): void
    {
        if (is_string($value) || is_int($value) || is_float($value) || is_bool($value)) {
            $this->default($value);
        }
    }

    #[\Override]
    protected function drawsInlineLabel(): bool
    {
        return false;
    }

    #[\Override]
    protected function derivesLabel(): bool
    {
        return false;
    }

    #[\Override]
    public function label(string|Closure $label): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so label() would never be drawn. Remove the call, or use a visible field if the value needs a label.');
    }

    #[\Override]
    public function helperText(string|Closure $helperText): static
    {
        throw new InvalidArgumentException('Hidden renders no control at all, so helperText() would never be drawn. Remove the call, or use a visible field if the value needs guidance text.');
    }

    #[\Override]
    public function hint(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function hintIcon(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function hintAction(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function hintActions(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function hintColor(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function hiddenLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function inlineLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function aboveLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function belowLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function beforeLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function afterLabel(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function aboveContent(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function belowContent(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function beforeContent(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function afterContent(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function aboveErrorMessage(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    #[\Override]
    public function belowErrorMessage(mixed ...$arguments): never
    {
        $this->refuseChrome(__FUNCTION__);
    }

    private function refuseChrome(string $method): never
    {
        throw new InvalidArgumentException(sprintf('Hidden renders no control and no field frame, so %s() would never be drawn. Remove the call, or use a visible field.', $method));
    }

    /**
     * The wrapper bag is refused here rather than at its setter, which stays Field's one bag
     * surface.
     *
     * @return array<string, mixed>
     */
    #[\Override]
    protected function resolveProps(): array
    {
        $props = parent::resolveProps();

        if (array_key_exists('extraFieldWrapperAttributes', $props)) {
            $this->refuseChrome('extraFieldWrapperAttributes');
        }

        return $props;
    }

    #[\Override]
    protected function type(): string
    {
        return 'hidden';
    }
}
