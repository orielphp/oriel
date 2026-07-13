<?php

namespace Oriel\Oriel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @see \Oriel\Oriel\Oriel
 */
class Oriel extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Oriel\Oriel\Oriel::class;
    }
}
