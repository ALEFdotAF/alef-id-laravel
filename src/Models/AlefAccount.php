<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AlefAccount extends Model
{
    protected $table = 'alef_id_accounts';

    protected $fillable = [
        'user_id',
        'issuer',
        'subject',
        'issuer_hash',
        'subject_hash',
    ];

    public function user(): BelongsTo
    {
        $model = config('alef-id.user_model', 'App\\Models\\User');

        return $this->belongsTo($model, 'user_id');
    }

    public function resolveUser(): Authenticatable
    {
        $user = $this->getAttribute('user');

        if (! $user instanceof Authenticatable) {
            throw new \UnexpectedValueException('The configured ALEF ID user model must implement Authenticatable.');
        }

        return $user;
    }
}
