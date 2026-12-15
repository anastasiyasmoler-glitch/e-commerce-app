<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\CatalogIndexIngestService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;

class ReindexFromProjectionsJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public ?int $storeId = null,
    ) {}

    public function handle(CatalogIndexIngestService $ingest): void
    {
        $ingest->reindexFromProjections($this->storeId);
    }
}
