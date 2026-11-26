<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Contracts;

/** A colour from the shared vocabulary (primary, danger, gray, success, warning, info) for a case. v5's contract of the same name, narrowed to a string the wire carries (ADR-0156). */
interface HasColor
{
    public function getColor(): ?string;
}
