@php($size = $product->has_options ? $product->sizes->first() : null)
<article class="tile tone-{{ $tone ?? $product->category->tone }} bg-tone flex flex-col overflow-hidden rounded-xl">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="relative overflow-hidden">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover">
            @if(($badge ?? null) !== null)
                <span class="absolute left-3 top-3 rounded bg-ink px-2 py-0.5 text-sm font-semibold text-white">{{ $badge }}</span>
            @endif
        </div>
        <div class="px-3 pb-2 sm:px-4">
            <h3 class="text-lg sm:text-xl">{{ $product->name }}</h3>
            <p class="mt-1 line-clamp-2 text-sm">{{ $product->description }}</p>
        </div>
    </a>
    <div class="flex items-center justify-between gap-2 px-3 pb-3 sm:px-4 sm:pb-4">
        <p class="money text-lg font-bold">@vnd($product->price + ($size?->price ?? 0))</p>
        @if(! $product->has_options || $size)
            <form action="{{ route('cart.add') }}" method="POST" data-quick-add>
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <input type="hidden" name="quantity" value="1">
                <button class="btn btn-ink w-11 px-0" aria-label="Thêm nhanh {{ $product->name }} vào giỏ" title="Thêm nhanh{{ $size ? ', '.$size->label : '' }}"><x-icon name="plus" /></button>
            </form>
        @endif
    </div>
</article>
