@php($clear = $product->hasCutout())
<article class="tile tone-{{ $tone }} flex flex-col">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="scene {{ ! $product->has_options ? 'top' : ($tone === 'matcha' || $tone === 'yolk' ? 'green' : '') }}">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="{{ ! $clear ? 'h-full w-full object-cover' : ($product->has_options ? 'aspect-square w-full scale-110' : 'top-0 my-auto aspect-square w-full') }}">
            @if($badge ?? null)<span class="ribbon">{{ $badge }}</span>@endif
        </div>
        <h3 class="mt-3 text-base leading-snug lg:text-lg">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-1 flex items-center justify-between gap-2"><p class="money font-bold text-sate">@vnd($price)</p>@include('partials.quick-add', ['addClass' => 'btn w-11 border-sate px-0 text-sate hover:bg-sate hover:text-white'])</div>
</article>
