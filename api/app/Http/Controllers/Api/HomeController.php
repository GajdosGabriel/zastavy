<?php

namespace App\Http\Controllers\Api;

use App\Filters\ProductFilter;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductVariant;

class HomeController extends Controller
{
    public function index(ProductFilter $productFilter)
    {
        request()->validate([
            'bySearchInput' => 'nullable|string|max:200',
            'byCategory' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
            'inStock' => 'nullable|boolean',
            'priceFrom' => 'nullable|numeric|min:0',
            'priceTo' => 'nullable|numeric|min:0',
            'sort' => 'nullable|in:default,price_asc,price_desc,name_asc',
        ]);
        $productFilter = new ProductFilter(new \Illuminate\Http\Request(request()->only([
            'bySearchInput', 'byCategory', 'byAttribute', 'inStock', 'priceFrom', 'priceTo',
        ])));
        $query = Product::wherePublished(1)
            ->with(['variants.image', 'defaultVariant.image', 'images', 'categories'])
            ->filter($productFilter);

        $sort = request()->input('sort', 'default');
        $minPriceSub = ProductVariant::selectRaw('MIN(COALESCE(NULLIF(sale_price, 0), price))')
            ->whereColumn('product_variants.product_id', 'products.id')
            ->where('published', true)
            ->whereNull('deleted_at');

        match ($sort) {
            'price_asc' => $query->orderBy($minPriceSub, 'asc')->orderBy('products.id'),
            'price_desc' => $query->orderBy($minPriceSub, 'desc')->orderBy('products.id'),
            'name_asc' => $query->orderBy('products.name', 'asc')->orderBy('products.id'),
            default => $query->orderBy('products.id'),
        };

        $products = $query->paginate(15)->withQueryString();

        return ProductResource::collection($products);
    }

    public function show(Product $product)
    {
        $staff = request()->user('sanctum');
        if (! $product->published) {
            abort_unless($staff?->isStaff() && $staff->can('view', $product), 404);
        }

        return response(new ProductResource($product->load([
            'images',
            'categories',
            'variants.attributeValues.attribute',
            'variants.image',
            'defaultVariant.image',
            'attributesTaxonomy.values',
        ])));
    }
}
