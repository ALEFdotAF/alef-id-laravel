<?php

declare(strict_types=1);

namespace App\AlefId;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class ProvisionAlefUser
{
    public function __invoke(array $claims): User
    {
        return User::query()->create([
            'name' => isset($claims['name']) && is_string($claims['name'])
                ? mb_substr($claims['name'], 0, 255)
                : null,
            'email' => isset($claims['email']) && is_string($claims['email'])
                ? mb_substr($claims['email'], 0, 255)
                : null,
            'password' => Hash::make(Str::random(64)),
        ]);
    }
}
