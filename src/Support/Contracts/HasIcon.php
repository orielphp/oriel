<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Contracts;

/** An icon registry name for a case. v5's contract of the same name, narrowed to a string the wire carries (ADR-0156). */
interface HasIcon
{
    public function getIcon(): ?string;
}
