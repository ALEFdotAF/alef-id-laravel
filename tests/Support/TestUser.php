<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Tests\Support;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class TestUser extends Authenticatable
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password'];
}
