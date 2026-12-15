<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property array<string, mixed> $payload
 * @property Carbon|null $published_at
 * @property Carbon|null $locked_until
 * @property Carbon|null $dead_at
 */
#[Fillable([
    'topic',
    'key',
    'payload',
    'published_at',
    'attempts',
    'locked_until',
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
