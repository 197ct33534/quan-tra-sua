<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một câu hỏi cho khách: size, topping, cốt bánh... `product_id` null là nhóm dùng chung cho nhiều món. */
class OptionGroup extends Model
{
    public const MAX_PER_PRODUCT = 10;

    protected $attributes = ['is_multiple' => false, 'is_required' => false, 'sort_order' => 0];

    protected $fillable = [
        'product_id', 'name', 'is_multiple', 'is_required', 'max_select', 'sort_order',
    ];

    protected $casts = [
        'is_multiple' => 'boolean',
        'is_required' => 'boolean',
        'max_select' => 'integer',
        'sort_order' => 'integer',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('sort_order')->orderBy('id');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot('sort_order');
    }

    public function scopeShared($query)
    {
        return $query->whereNull('option_groups.product_id'); // ghi rõ bảng vì bảng nối cũng có cột này
    }

    /** @return Collection<int, Option> */
    public function availableOptions(): Collection
    {
        return $this->options->where('is_available', true);
    }

    /** Lựa chọn mặc định còn bán. Chỉ nhóm chọn một, bắt buộc mới có; mặc định đã hết thì không lấy cái khác thay. */
    public function defaultOption(): ?Option
    {
        return $this->is_required && ! $this->is_multiple ? $this->availableOptions()->firstWhere('is_default', true) : null;
    }
}
