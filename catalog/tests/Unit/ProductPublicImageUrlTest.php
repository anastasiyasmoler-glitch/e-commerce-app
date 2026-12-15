<?php

namespace Tests\Unit;

use App\Support\ProductPublicImageUrl;
use Tests\TestCase;

class ProductPublicImageUrlTest extends TestCase
{
    public function test_builds_gateway_url_for_bare_object_key(): void
    {
        config(['app.gateway_url' => 'https://shop.example.test']);

        $this->assertSame(
            'https://shop.example.test/product-images/sofa-grey.jpg',
            ProductPublicImageUrl::fromStoragePath('sofa-grey.jpg'),
        );
    }

    public function test_builds_gateway_url_when_path_includes_bucket_prefix(): void
    {
        config(['app.gateway_url' => 'https://shop.example.test']);

        $this->assertSame(
            'https://shop.example.test/product-images/sofa-grey.jpg',
            ProductPublicImageUrl::fromStoragePath('product-images/sofa-grey.jpg'),
        );
    }

    public function test_returns_null_for_empty_path(): void
    {
        $this->assertNull(ProductPublicImageUrl::fromStoragePath(null));
        $this->assertNull(ProductPublicImageUrl::fromStoragePath(''));
    }
}
