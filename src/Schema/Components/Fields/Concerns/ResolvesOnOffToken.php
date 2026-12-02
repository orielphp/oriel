<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Fields\Concerns;

/** True sends `on`, false `off`, a non empty string as the token, anything else nothing. */
trait ResolvesOnOffToken
{
    private function onOffToken(mixed $value): ?string
    {
        return match (true) {
            $value === true => 'on',
            $value === false => 'off',
            is_string($value) && $value !== '' => $value,
            default => null,
        };
    }
}
