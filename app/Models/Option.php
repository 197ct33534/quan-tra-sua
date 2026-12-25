<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Option extends Model
{
    protected $attributes = ['price' => 0, 'is_available' => true, 'is_default' => false, 'sort_order' => 0];

    protected $fillable = [
        'option_group_id', 'name', 'label', 'price', 'is_available', 'is_default', 'sort_order',
    ];

    protected $casts = [
        'price' => 'integer',
        'is_available' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    /** Chữ in trên tem. */
    public function printLabel(): string
    {
        return filled($this->label) ? $this->label : $this->name;
    }

    /**
     * Bản chụp dùng chung cho dòng giỏ hàng và `order_items.options`.
     *
     * @return array{group_id: int, group: string, multiple: bool, id: int, name: string, label: ?string, price: int}
     */
    public function snapshot(OptionGroup $group): array
    {
        return [
            'group_id' => $group->id,
            'group' => $group->name,
            'multiple' => $group->is_multiple,
            'id' => $this->id,
            'name' => $this->name,
            'label' => $this->label,
            'price' => $this->price,
        ];
    }
}
