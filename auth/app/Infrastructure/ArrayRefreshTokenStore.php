<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Contracts\Auth\RefreshTokenStore;

class ArrayRefreshTokenStore implements RefreshTokenStore
{
    /** @var array<string, int> */
    private array $tokens = [];

    /** @var array<string, array{tokens: array{access_token: string, refresh_token: string, token_type: string, expires_in: int}, expires_at: int}> */
    private array $rotationReplays = [];

    public function put(int $userId, string $plainToken, int $ttlSeconds): void
    {
        $this->tokens[$this->hash($plainToken)] = $userId;
    }

    public function userIdFor(string $plainToken): ?int
    {
        return $this->tokens[$this->hash($plainToken)] ?? null;
    }

    public function claim(string $plainToken): ?int
    {
        $hash = $this->hash($plainToken);

        $userId = $this->tokens[$hash] ?? null;

        if ($userId === null) {
            return null;
        }

        unset($this->tokens[$hash]);

        return $userId;
    }

    public function forget(int $userId, string $plainToken): void
    {
        unset($this->tokens[$this->hash($plainToken)]);
    }

    public function forgetAll(int $userId): void
    {
        foreach ($this->tokens as $hash => $ownerId) {
            if ($ownerId === $userId) {
                unset($this->tokens[$hash]);
            }
        }
    }

    public function rememberRotatedTokens(string $consumedPlainToken, array $tokens, int $ttlSeconds): void
    {
        $hash = $this->hash($consumedPlainToken);
        $this->rotationReplays[$hash] = [
            'tokens' => $tokens,
            'expires_at' => time() + max(1, $ttlSeconds),
        ];
    }

    public function replayRotatedTokens(string $plainToken): ?array
    {
        $hash = $this->hash($plainToken);
        $entry = $this->rotationReplays[$hash] ?? null;

        if ($entry === null || $entry['expires_at'] < time()) {
            unset($this->rotationReplays[$hash]);

            return null;
        }

        return $entry['tokens'];
    }

    private function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
