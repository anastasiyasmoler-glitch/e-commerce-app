<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListCatalogRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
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

        $listing = $this->catalog->productsPage(
            $storeId,
            $categoryId !== null ? (int) $categoryId : null,
            $page,
            $perPage,
            $includeDescendants,
        );

        return response()->json([
            'data' => ProductResource::collection($listing['products']),
            'meta' => $listing['meta'],
        ]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $storeId = $request->integer('store_id');
        if ($storeId < 1) {
            abort(422, 'store_id is required.');
        }

        $found = $this->catalog->product($storeId, $product->id);

        return response()->json([
            'data' => new ProductResource($found),
        ]);
    }
}
