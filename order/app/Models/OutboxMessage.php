<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed> $payload
 */
#[Fillable([
    'topic',
    'key',
    'payload',
    'published_at',
    'locked_by',
    'locked_until',
    'attempts',
    'last_error',
    'dead_at',
])]
class OutboxMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'published_at' => 'datetime',
            'locked_until' => 'datetime',
            'dead_at' => 'datetime',
        ];
    }
}
