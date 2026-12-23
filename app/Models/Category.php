<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    /** Màu nền danh mục trên trang bán hàng. */
    public const TONES = ['taro' => 'Tím khoai môn', 'matcha' => 'Xanh trà', 'ember' => 'Cam sa tế', 'yolk' => 'Vàng nướng'];

    protected $attributes = ['tone' => 'taro'];

    protected $fillable = [
        'tone', 'name', 'slug', 'description', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function availableProducts(): HasMany
    {
        return $this->hasMany(Product::class)->available();
    }
}
