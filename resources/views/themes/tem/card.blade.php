<article class="tile shop-product tone-{{ $tone }} bg-tone flex flex-col overflow-hidden rounded-xl">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="relative overflow-hidden">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover">
            @if(($badge ?? null) !== null)
                <span class="absolute left-3 top-3 rounded bg-ink px-2 py-0.5 text-sm font-semibold text-paper">{{ $badge }}</span>
            @endif
        </div>
        <div class="px-3 pb-2 sm:px-4">
            <h3 class="text-lg sm:text-xl">{{ $product->name }}</h3>
            <p class="mt-1 line-clamp-2 text-sm">{{ $product->description }}</p>
        </div>
    </a>
    <div class="flex items-center justify-between gap-2 px-2 pb-3 min-[375px]:px-3 sm:px-4 sm:pb-4">
        <p class="money text-lg font-bold">@include('partials.price')@if($priceNote)<small class="block text-xs font-medium whitespace-normal text-ink-soft">{{ $priceNote }}</small>@endif</p>
        <div class="flex items-center gap-2">
            @if($customizable)
                <a href="{{ route('products.show', $product->slug) }}" class="customize" aria-label="Tùy chọn {{ $product->name }}">Tùy chọn</a>
            @endif
            @include('partials.quick-add')
        </div>
    </div>
</article>
