<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support\Contracts;

/** A line drawn under a case's option on Radio and CheckboxList. v5's contract of the same name, narrowed to a string the wire carries (ADR-0156). */
interface HasDescription
{
    public function getDescription(): ?string;
}
