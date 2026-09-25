<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Utilities;

use Oriel\Oriel\Schema\Support\FormState;
use Oriel\Oriel\Schema\Support\StatePath;

/**
 * v5's Get, so `visible(fn (Get $get) => $get('type') === 'company')` reads the same. A path is
 * relative by default, as in v5: inside a repeater row, `$get('kind')` means that row's `kind`. An
 * unknown path returns null, so a chain of conditions on hidden fields collapses as expected.
 */
final readonly class Get
{
    public function __construct(
        private FormState $state,
        private string $prefix = '',
    ) {}

    public function __invoke(string $path = '', bool $isAbsolute = false): mixed
    {
        return $this->state->get(StatePath::resolve($this->prefix, $path, $isAbsolute));
    }
}
