<?php

declare(strict_types=1);

namespace App\Data;

readonly class NotificationHistoryFilters
{
    public function __construct(
        public ?string $status = null,
        public ?string $channel = null,
        public ?string $recipient = null,
        public ?string $from = null,
        public ?string $to = null,
        public int $page = 1,
        public int $perPage = 25,
    ) {}

    public function isEmpty(): bool
    {
        return $this->status === null
            && $this->channel === null
            && ($this->recipient === null || $this->recipient === '')
            && ($this->from === null || $this->from === '')
            && ($this->to === null || $this->to === '');
    }
}
