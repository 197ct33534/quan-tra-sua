<?php

namespace App\Models;

use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'price',
        'image', 'is_featured', 'is_available', 'has_options', 'sort_order',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'is_available' => 'boolean',
        'has_options' => 'boolean',
        'price' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(function (Product $product) {
            if ($product->has_options && $product->sizes()->doesntExist()) {
                $product->seedDefaultSizes();
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(ProductSize::class)->orderBy('sort_order')->orderBy('id');
    }

    public function sizeFee(?string $size): int
    {
        if (! $size) {
            return 0;
        }

        return (int) ($this->sizes()->where('code', $size)->value('price') ?? 0);
    }

    public function seedDefaultSizes(): void
    {
        $defaults = [
            ['S', 'Nhỏ (S)', 0, 0],
            ['M', 'Vừa (M)', 5000, 1],
            ['L', 'Lớn (L)', 10000, 2],
        ];

        foreach ($defaults as [$code, $label, $price, $sort]) {
            $this->sizes()->create([
                'code' => $code,
                'label' => $label,
                'price' => $price,
                'sort_order' => $sort,
            ]);
        }
    }

    public function getImageUrlAttribute(): string
    {
        if ($this->image && Storage::disk('public')->exists($this->image)) {
            return Storage::disk('public')->url($this->image);
        }

        // Chưa tải ảnh lên thì dùng ảnh có sẵn theo tên món.
        $demo = 'images/products/'.$this->slug.'.jpg';
        if (is_file(public_path($demo))) {
            return asset($demo);
        }

        return asset('images/product.svg');
    }

    /** Ảnh đã tách nền thì giao diện cho ly nổi tự do, ảnh chụp thường thì đặt trong khung. */
    public function hasCutout(): bool
    {
        $disk = Storage::disk('public');
        if (! $this->image || ! $disk->exists($this->image) || ! ($file = fopen($disk->path($this->image), 'rb'))) {
            return false;
        }
        $head = fread($file, 26);
        fclose($file);

        return match (true) {
            str_starts_with($head, "\x89PNG") => in_array(ord($head[25] ?? "\0"), [4, 6], true),
            substr($head, 8, 8) === 'WEBPVP8X' => (bool) (ord($head[20] ?? "\0") & 0x10),
            default => false,
        };
    }

    public function scopeAvailable($query)
    {
        return $query->where('is_available', true)->whereHas('category', fn ($q) => $q->where('is_active', true));
    }

    /** Khớp tên, hoặc khớp slug để gõ không dấu / chữ hoa vẫn ra món. */
    public function scopeSearch($query, string $term)
    {
        $slug = Str::slug($term);

        return $query->where(function ($q) use ($term, $slug) {
            $q->whereRaw(Like::sql('products.name'), [Like::contains(trim($term))]);
            if ($slug !== '') {
                $q->orWhereRaw(Like::sql('products.slug'), [Like::contains($slug)]);
            }
        });
    }

    public static function bestSellerQuery(): Builder
    {
        $sales = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.created_at', [now()->subDays(30), now()])
            ->where('orders.status', '!=', 'cancelled')
            ->selectRaw('product_id, SUM(quantity) as sold')
            ->groupBy('product_id');

        return static::available()->joinSub($sales, 'sales', 'sales.product_id', '=', 'products.id')
            ->orderByDesc('sales.sold')->orderBy('products.id')->limit(8);
    }
}
