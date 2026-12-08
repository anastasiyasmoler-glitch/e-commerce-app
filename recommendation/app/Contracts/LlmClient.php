<?php

declare(strict_types=1);

namespace App\Contracts;

interface LlmClient
{
    /**
     * Turn product or query text into a vector for similarity search.
     *
     * @param  'RETRIEVAL_DOCUMENT'|'RETRIEVAL_QUERY'  $taskType
     * @return list<float>
     */
    public function embed(string $text, string $taskType = 'RETRIEVAL_DOCUMENT'): array;

    /**
     * Generate a short answer from a prompt (chat). Must not invent catalog SKUs.
     */
    public function generate(string $prompt, bool $isChat = true): string;
}
