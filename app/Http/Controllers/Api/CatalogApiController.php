<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductView;
use App\Models\Sale;
use App\Services\RecommendationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogApiController extends Controller
{
    use ApiHelpers;

    private function baseQuery()
    {
        return Product::where('is_active', true)->with('category')->withAvg('reviews', 'rating')->withCount('reviews');
    }

    public function home(Request $request, RecommendationService $recommendations): JsonResponse
    {
        $wish = $this->wishlistIds();

        return response()->json([
            'sales'      => Sale::active()->get()->map(fn ($s) => $this->saleData($s))->values(),
            'upcoming_sales' => Sale::upcoming()->orderBy('start_date')->get()->map(fn ($s) => $this->saleData($s))->values(),
            'categories' => $this->categories(),
            'recommended' => $recommendations->forHome($request->user())->map(fn ($p) => $this->productData($p, $wish))->values(),
            'latest'     => $this->baseQuery()->latest()->take(8)->get()->map(fn ($p) => $this->productData($p, $wish))->values(),
        ]);
    }

    private function categories()
    {
        return Category::all()->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'image' => $this->imageUrl($c->image),
        ])->values();
    }

    /** Same filters as the website products page. */
    public function products(Request $request): JsonResponse
    {
        $query = $this->baseQuery();

        if ($request->category) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $request->category));
        }
        if ($request->brand) {
            $query->where('brand', $request->brand);
        }
        if ($request->filled('min_price')) {
            $query->whereRaw('COALESCE(discount_price, price) >= ?', [$request->min_price]);
        }
        if ($request->filled('max_price')) {
            $query->whereRaw('COALESCE(discount_price, price) <= ?', [$request->max_price]);
        }
        if ($request->search) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('name', 'like', "%$s%")
                ->orWhere('brand', 'like', "%$s%")
                ->orWhere('description', 'like', "%$s%"));
        }

        if ($request->sort === 'price_asc') {
            $query->orderBy('price');
        } elseif ($request->sort === 'price_desc') {
            $query->orderByDesc('price');
        } else {
            $query->latest();
        }

        $page = $query->paginate(12);
        $wish = $this->wishlistIds();

        return response()->json([
            'data'         => collect($page->items())->map(fn ($p) => $this->productData($p, $wish))->values(),
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'categories'   => $this->categories(),
            'brands'       => Product::where('is_active', true)->whereNotNull('brand')->where('brand', '!=', '')
                ->distinct()->orderBy('brand')->pluck('brand'),
        ]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        abort_unless($product->is_active, 404);

        ProductView::create([
            'user_id'     => $request->user()->id,
            'product_id'  => $product->id,
            'category_id' => $product->category_id,
            'viewed_at'   => now(),
        ]);

        $product->loadMissing('category');
        $wish = $this->wishlistIds();

        $reviews = $product->reviews()->with('user')->latest()->take(20)->get()->map(fn ($r) => [
            'id'               => $r->id,
            'user'             => $r->user?->name ?? 'Customer',
            'rating'           => $r->rating,
            'comment'          => $r->comment,
            'images'           => $this->reviewImages($r),
            'admin_reply'      => $r->admin_reply,
            'admin_replied_at' => $r->admin_replied_at?->toIso8601String(),
            'created_at'       => $r->created_at?->toIso8601String(),
        ])->values();

        $related = $this->baseQuery()->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)->take(4)->get()
            ->map(fn ($p) => $this->productData($p, $wish))->values();

        return response()->json([
            'product'     => $this->productData($product, $wish) + ['description' => $product->description],
            'reviews'     => $reviews,
            'related'     => $related,
        ]);
    }

    public function sale(Sale $sale): JsonResponse
    {
        abort_unless($sale->isActive() || $sale->isUpcoming(), 404);

        $wish = $this->wishlistIds();
        $products = $sale->products()->where('is_active', true)->where('stock', '>', 0)
            ->with('category')->withAvg('reviews', 'rating')->withCount('reviews')->get()
            ->map(fn ($p) => $this->productData($p, $wish))->values();

        return response()->json(['sale' => $this->saleData($sale), 'products' => $products]);
    }
}
