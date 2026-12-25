{{-- Giá hiển thị của món. `prefix` đổi chữ "Từ " khi giá nằm giữa câu. --}}
{{ $product->priceLabel($prefix ?? 'Từ ') }}