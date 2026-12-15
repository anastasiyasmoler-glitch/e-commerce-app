<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Schedule;

Schedule::command('saga:expire-stale-orders')->everyFiveMinutes();
Schedule::command('outbox:prune-published')->daily();
