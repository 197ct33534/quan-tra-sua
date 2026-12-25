<?php

namespace Tests\Concerns;

use App\Models\Product;

/** Dữ liệu hai form thêm món, đúng như trình duyệt của khách gửi lên. */
trait PostsCartForms
{
    use BuildsOptions;

    /**
     * Form trang món. Nhóm bắt buộc không nêu thì lấy lựa chọn được chọn sẵn.
     *
     * @param  list<string>  $labels  Chữ in trên tem.
     */
    protected function itemForm(Product $product, array $labels = [], int $quantity = 1): array
    {
        return ['product_id' => $product->id, 'quantity' => $quantity, 'form_end' => 1]
            + $this->optionInput($product, $this->pick($product, $labels));
    }

    /** Form thêm nhanh trên thực đơn. */
    protected function quickForm(Product $product): array
    {
        return ['product_id' => $product->id, 'quantity' => 1, 'defaults' => $product->fresh()->quickAddDigest()];
    }
}
