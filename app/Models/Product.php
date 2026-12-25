<?php

namespace App\Models;

use App\Services\OptionGroupWriter;
use App\Support\Digest;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    /** Cách giao diện bày ảnh món. */
    public const IMAGE_STYLES = ['cup' => 'Ly', 'plate' => 'Đĩa', 'default' => 'Ảnh thường'];

    protected $attributes = ['image_style' => 'default'];

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'price',
        'image', 'is_featured', 'is_available', 'has_options', 'image_style', 'sort_order',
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

    /** Nhóm lựa chọn theo thứ tự khách thấy. Các hàm bên dưới dùng quan hệ này, nên danh sách món phải nạp sẵn `optionGroups.options`. */
    public function optionGroups(): BelongsToMany
    {
        return $this->belongsToMany(OptionGroup::class)->withPivot('sort_order')->orderByPivot('sort_order')->orderBy('option_groups.id');
    }

    /** Nhóm chỉ món này có, sửa ngay trong form món. */
    public function ownGroups(): Collection
    {
        return $this->optionGroups->loadMissing('options')->whereNotNull('product_id');
    }

    /** Mã của mọi thứ form món ghi đè. Gửi kèm form để biết có ai sửa trong lúc form đang mở. */
    public function formVersion(): string
    {
        return Digest::of([
            $this->only(['id', 'category_id', 'name', 'description', 'price', 'image', 'image_style', 'is_featured', 'is_available', 'sort_order']),
            $this->optionGroups->map(fn (OptionGroup $group) => [$group->id, (int) $group->pivot->sort_order])->all(),
            $this->ownGroups()->map(fn (OptionGroup $group) => OptionGroupWriter::version($group))->values()->all(),
        ]);
    }

    /**
     * Mặc định còn bán của các nhóm chọn một, bắt buộc.
     *
     * @return list<array{group_id: int, group: string, multiple: bool, id: int, name: string, label: ?string, price: int}>
     */
    public function defaultSelection(): array
    {
        return $this->optionGroups->map(fn (OptionGroup $group) => $group->defaultOption()?->snapshot($group))->filter()->values()->all();
    }

    /** Thêm vào giỏ được mà không cần hỏi khách. */
    public function canQuickAdd(): bool
    {
        return ! $this->hasFromPrice();
    }

    /** Nhóm bắt buộc đầu tiên đã hết sạch lựa chọn: món chưa mua được. */
    public function blockedGroup(): ?OptionGroup
    {
        return $this->optionGroups->first(fn (OptionGroup $group) => $group->is_required && $group->availableOptions()->isEmpty());
    }

    /** Giá món cộng phụ thu mặc định. Nhóm bắt buộc không có mặc định còn bán thì cộng mức thấp nhất còn bán. */
    public function displayPrice(): int
    {
        return $this->price + $this->optionGroups->where('is_required', true)
            ->sum(fn (OptionGroup $group) => $group->defaultOption()?->price ?? (int) $group->availableOptions()->min('price'));
    }

    /** Giá hiển thị là giá thấp nhất, vì khách còn phải tự chọn ở một nhóm bắt buộc. */
    public function hasFromPrice(): bool
    {
        return $this->optionGroups->contains(fn (OptionGroup $group) => $group->is_required && ! $group->defaultOption());
    }

    /** Giá in cho khách. Món đang bị chặn thì không có "Từ": không còn gì để chọn. */
    public function priceLabel(string $prefix = 'Từ '): string
    {
        return ($this->hasFromPrice() && ! $this->blockedGroup() ? $prefix : '').number_format($this->displayPrice(), 0, ',', '.').'đ';
    }

    /** Mã của những gì khách sẽ nhận khi thêm nhanh. Null khi không thêm nhanh được. */
    public function quickAddDigest(): ?string
    {
        if (! $this->canQuickAdd()) {
            return null;
        }

        $defaults = $this->optionGroups->map(fn (OptionGroup $group) => $group->defaultOption())->filter()->sortBy('id')
            ->map(fn (Option $option) => [$option->id, $option->name, $option->printLabel()])->values()->all();

        return Digest::of([$this->id, $this->name, $this->displayPrice(), $defaults]);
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
