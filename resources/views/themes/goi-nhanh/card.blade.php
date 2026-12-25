<article class="tile sheetcard tone-{{ $tone }} grid grid-cols-[6.5rem_1fr] gap-3 p-2.5">
    <a href="{{ route('products.show', $product->slug) }}" class="bg-tone block self-start overflow-hidden rounded-2xl" tabindex="-1" aria-hidden="true"><img src="{{ $product->image_url }}" alt="" width="480" height="480" loading="lazy" class="pour aspect-square w-full scale-105 object-cover"></a>
    <div class="flex min-w-0 flex-col">
        <a href="{{ route('products.show', $product->slug) }}" class="block grow pt-1">
            <h3 class="text-base font-bold">{{ $product->name }}</h3>
            <p class="mt-0.5 line-clamp-1 text-sm text-ink-soft">{{ $badge ?? $product->description }}</p>
        </a>
        <div class="flex items-center justify-between gap-2"><p class="money font-bold text-sate-ink">@include('partials.price')</p>@include('partials.quick-add', ['addClass' => 'btn btn-go w-11 px-0'])</div>
    </div>
</article>
