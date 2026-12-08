<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListCatalogRequest;
use App\Models\Product;
use App\Models\Stock;
use App\Services\CatalogReadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly CatalogReadService $catalog,
    ) {}

    public function index(ListCatalogRequest $request): JsonResponse
    {
        $storeId = (int) $request->validated('store_id');
        $categoryId = $request->validated('category_id');
        $page = (int) ($request->validated('page') ?? 1);
        $perPage = (int) ($request->validated('per_page') ?? 20);
        $includeDescendants = $request->boolean('include_descendants', true);

        $rows = $this->catalog->products(
            $storeId,
            $categoryId !== null ? (int) $categoryId : null,
            $page,
            $perPage,
            $includeDescendants,
        )->map(fn (Product $product) => $this->present($product))->values();

        return response()->json(['data' => $rows]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $storeId = $request->integer('store_id');
        if ($storeId < 1) {
            abort(422, 'store_id is required.');
        }

        $found = $this->catalog->product($storeId, $product->id);

        return response()->json(['data' => $this->present($found)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Product $product): array
    {
        $stock = $product->stock;

        return [
            'id' => $product->id,
            'store_id' => $product->store_id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'description' => $product->description,
            'sku' => $product->sku,
            'price' => $product->price,
            'attributes' => $product->attributesMap(),
            'image' => $product->image,
            'image_url' => $this->publicImageUrl($product->image),
            'stock' => [
                'available' => $this->availableStock($stock),
            ],
        ];
    }

    private function availableStock(?Stock $stock): int
    {
        if ($stock === null) {
            return 0;
        }

        return max(0, $stock->quantity - $stock->reserved);
    }

    private function publicImageUrl(?string $path): ?string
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
