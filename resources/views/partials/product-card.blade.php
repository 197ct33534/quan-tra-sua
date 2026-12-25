@php
    $tone ??= $product->category->tone;
    // Nhóm làm đổi giá: đáng để khách mở trang món. Dòng dưới giá ghi mức mà giá đang hiện đã tính.
    $paidGroups = $product->optionGroups->filter(fn ($group) => $group->availableOptions()->max('price') > 0);
    // Thẻ đã có nút "Chọn" sang cùng trang thì không cần thêm link này, hai nút cạnh nhau còn tràn khỏi thẻ trên điện thoại.
    $customizable = $paidGroups->isNotEmpty() && $product->canQuickAdd();
    $noteGroup = $paidGroups->first(fn ($group) => $group->is_required && ! $group->is_multiple);
    $priceNote = ($default = $noteGroup?->defaultOption()) ? \App\Models\OrderItem::customerChoice($default->snapshot($noteGroup)) : null;
@endphp
@include('themes.'.$settings->theme().'.card')
