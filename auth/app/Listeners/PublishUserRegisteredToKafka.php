<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\PublishUserRegisteredJob;
use App\Models\User;
use Illuminate\Auth\Events\Registered;

class PublishUserRegisteredToKafka
{
    public function handle(Registered $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        PublishUserRegisteredJob::dispatch(
            (int) $user->id,
            (string) $user->email,
            (string) $user->name,
        )->afterCommit();
    }
}
