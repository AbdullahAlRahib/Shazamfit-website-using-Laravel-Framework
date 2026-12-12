<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Shared helpers for the mobile API controllers. */
trait ApiHelpers
{
    private ?Collection $activeSalesCache = null;

    protected function activeSales(): Collection
    {
        return $this->activeSalesCache ??= Sale::active()->with('products:id')->get();
    }

    /** Price after the best running sale (same rule as the website cart). */
    protected function finalPrice(Product $p): float
    {
        $price = (float) $p->effective_price;
        $best  = $price;

        foreach ($this->activeSales() as $sale) {
            if ($sale->products->contains('id', $p->id)) {
                $d = $sale->getDiscountedPrice($price);
                if ($d < $best) {
                    $best = $d;
                }
            }
        }

        return round($best, 2);
    }

    /** Full URL of an image. Uses APP_URL so the phone can open it. */
    protected function imageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim(config('app.url'), '/') . '/' . ltrim($path, '/');
    }

    /** URL of a file saved on the public disk (profile / review photos). */
    protected function storageUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return rtrim(config('app.url'), '/') . '/storage/' . ltrim($path, '/');
    }

    protected function reviewImages($review): array
    {
        return collect($review->images ?? [])->map(fn ($p) => $this->storageUrl($p))->values()->all();
    }

    protected function wishlistIds(): array
    {
        return request()->user()->wishlists()->pluck('product_id')->all();
    }

    protected function productData(Product $p, array $wishlisted = []): array
    {
        $final = $this->finalPrice($p);
        $attrs = $p->getAttributes();

        return [
            'id'            => $p->id,
            'name'          => $p->name,
            'brand'         => $p->brand,
            'weight'        => $p->weight,
            'flavor'        => $p->flavor,
            'category'      => $p->category?->name,
            'price'         => (float) $p->price,
            'final_price'   => $final,
            'has_discount'  => $final < (float) $p->price,
            'image'         => $this->imageUrl($p->image),
            'stock'         => (int) $p->stock,
            'in_stock'      => $p->stock > 0,
            'rating'        => array_key_exists('reviews_avg_rating', $attrs)
                ? round((float) $attrs['reviews_avg_rating'], 1) : (float) $p->average_rating,
            'reviews_count' => $attrs['reviews_count'] ?? $p->reviews()->count(),
            'wishlisted'    => in_array($p->id, $wishlisted),
        ];
    }

    protected function saleData(Sale $s): array
    {
        return [
            'id'             => $s->id,
            'name'           => $s->name,
            'description'    => $s->description,
            'banner'         => $this->storageUrl($s->banner_image),
            'badge_label'    => $s->badge_label,
            'badge_color'    => $s->badge_color,
            'discount_label' => $s->getDiscountLabel(0),
            'start_date'     => $s->start_date?->toIso8601String(),
            'end_date'       => $s->end_date?->toIso8601String(),
            'show_countdown' => (bool) $s->show_countdown,
            'status'         => $s->status,
        ];
    }

    protected function districts(): array
    {
        return [
            'Dhaka', 'Faridpur', 'Gazipur', 'Gopalganj', 'Kishoreganj',
            'Madaripur', 'Manikganj', 'Munshiganj', 'Narayanganj', 'Narsingdi',
            'Rajbari', 'Shariatpur', 'Tangail',
            'Mymensingh', 'Jamalpur', 'Netrokona', 'Sherpur',
            'Chittagong', 'Bandarban', 'Brahmanbaria', 'Chandpur', 'Comilla',
            "Cox's Bazar", 'Feni', 'Khagrachhari', 'Lakshmipur', 'Noakhali', 'Rangamati',
            'Sylhet', 'Habiganj', 'Moulvibazar', 'Sunamganj',
            'Rajshahi', 'Bogra', 'Chapainawabganj', 'Joypurhat', 'Naogaon',
            'Natore', 'Pabna', 'Sirajganj',
            'Rangpur', 'Dinajpur', 'Gaibandha', 'Kurigram', 'Lalmonirhat',
            'Nilphamari', 'Panchagarh', 'Thakurgaon',
            'Khulna', 'Bagerhat', 'Chuadanga', 'Jessore', 'Jhenaidah',
            'Kushtia', 'Magura', 'Meherpur', 'Narail', 'Satkhira',
            'Barisal', 'Barguna', 'Bhola', 'Jhalokati', 'Patuakhali', 'Pirojpur',
        ];
    }
}