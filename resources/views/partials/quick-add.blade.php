@if(! $product->has_options || $size)
    <form action="{{ route('cart.add') }}" method="POST" data-quick-add>
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <input type="hidden" name="quantity" value="1">
        <button class="{{ $addClass ?? 'btn btn-ink w-11 px-0' }}" aria-label="Thêm nhanh {{ $product->name }} vào giỏ" title="Thêm nhanh{{ $size ? ', '.$size->label : '' }}"><x-icon name="plus" />{{ $addText ?? '' }}</button>
    </form>
@endif
