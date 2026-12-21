<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

final class AlefId extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Alef\AlefId\Laravel\AlefId::class;
    }
}
