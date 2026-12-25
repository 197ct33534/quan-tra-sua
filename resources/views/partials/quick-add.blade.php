@if($product->canQuickAdd())
    @php($defaults = \App\Models\OrderItem::customerLine(['options' => $product->defaultSelection()]))
    <form action="{{ route('cart.add') }}" method="POST" data-quick-add>
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <input type="hidden" name="quantity" value="1">
        <input type="hidden" name="defaults" value="{{ $product->quickAddDigest() }}">
        <button class="{{ $addClass ?? 'btn btn-ink w-11 px-0' }}" aria-label="Thêm nhanh {{ $product->name }} vào giỏ" title="Thêm nhanh{{ $defaults !== '' ? ', '.$defaults : '' }}"><x-icon name="plus" />{{ $addText ?? '' }}</button>
    </form>
@elseif(! $product->blockedGroup())
    {{-- Khách còn phải tự chọn. Nút vuông chỉ vừa một biểu tượng nên nới ra cho vừa chữ. --}}
    <a href="{{ route('products.show', $product->slug) }}" class="{{ str_replace(['w-11', 'px-0', ' sm:w-12'], ['shrink-0', 'px-3', ''], $addClass ?? 'btn btn-ink w-11 px-0') }}" aria-label="Chọn {{ $product->name }}" data-choose>Chọn</a>
@endif
