<article class="tile tone-{{ $tone }} grid grid-cols-[5.5rem_1fr] items-center gap-4">
    <a href="{{ route('products.show', $product->slug) }}" class="bg-tone block overflow-hidden rounded" tabindex="-1" aria-hidden="true"><img src="{{ $product->image_url }}" alt="" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover"></a>
    <div class="min-w-0">
        <a href="{{ route('products.show', $product->slug) }}" class="block">
            @if($badge ?? null)<span class="copper block text-sm font-semibold">{{ $badge }}</span>@endif
            <h3 class="text-xl">{{ $product->name }}</h3>
            <p class="line-clamp-1 text-sm text-ink-soft">{{ $product->description }}</p>
        </a>
        <div class="mt-1 flex items-end gap-3"><p class="money copper text-lg font-bold">@include('partials.price')</p><span class="leader mb-2"></span>@include('partials.quick-add', ['addClass' => 'btn w-11 border-[#d39a69] px-0 text-[#dfa879] hover:bg-[#d39a69] hover:text-[#1f1206]'])</div>
    </div>
</article>
