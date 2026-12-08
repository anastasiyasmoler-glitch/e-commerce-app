<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExpireStaleOrdersService;
use Illuminate\Console\Command;

class ExpireStaleOrdersCommand extends Command
{
    protected $signature = 'saga:expire-stale-orders';

    protected $description = 'Cancel orders that exceeded saga timeouts and release stock when needed';

    public function handle(ExpireStaleOrdersService $expire): int
    {
        $count = $expire->run();
        $this->info("Expired {$count} stale order(s).");

        return self::SUCCESS;
    }
}
