<?php

declare(strict_types=1);

namespace App\Support;

final class ProductPublicImageUrl
{
    public static function fromStoragePath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $base = rtrim((string) config('app.gateway_url'), '/');
        $normalized = ltrim($path, '/');
        if (str_starts_with($normalized, 'product-images/')) {
            return $base.'/'.$normalized;
        }

        return $base.'/product-images/'.$normalized;
    }
}
