<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OutboxMessage;
use Illuminate\Console\Command;

class PrunePublishedOutboxCommand extends Command
{
    protected $signature = 'outbox:prune-published {--days=14 : Delete rows published more than this many days ago}';

    protected $description = 'Delete old published outbox rows to keep the table bounded';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = OutboxMessage::query()
            ->whereNotNull('published_at')
            ->where('published_at', '<', $cutoff)
            ->delete();

        $this->info("Pruned {$deleted} published outbox row(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
