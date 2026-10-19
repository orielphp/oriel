<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns;

use Closure;
use Oriel\Oriel\Schema\Enums\Operation;

/**
 * v5's container disabled(): every field inside reads as disabled and is not written, and a
 * field's own disabled(false) does not lift it. The condition never reaches the wire on the
 * container; each field below carries its own `disabled` prop.
 */
trait CanBeDisabled
{
    private bool|Closure $disabledCondition = false;

    public function disabled(bool|Closure $condition = true): static
    {
        $this->disabledCondition = $condition;

        return $this;
    }

    /**
     * v5's disabledOn(), as on a field.
     *
     * @param  Operation|string|array<Operation|string>  $operations
     */
    public function disabledOn(Operation|string|array $operations): static
    {
        $wanted = self::operationValues($operations);

        return $this->disabled(static fn (?string $operation): bool => $operation !== null && in_array($operation, $wanted, true));
    }

    protected function declaredDisabled(): bool|Closure|null
    {
        return $this->disabledCondition;
    }
}
