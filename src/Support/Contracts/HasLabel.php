<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Contracts;

/** The text drawn for a case: an option label, a column or entry value. v5's contract of the same name, narrowed to a string the wire carries (ADR-0156). */
interface HasLabel
{
    public function getLabel(): ?string;
}
