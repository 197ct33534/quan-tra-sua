<article class="tile tone-{{ $tone }} flex flex-col">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="blob"><img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover {{ $product->hasCutout() ? '' : 'wob' }}"></div>
        <h3 class="text-2xl leading-tight">{{ $product->name }}</h3>
        @if($badge ?? null)<p class="font-display text-lg leading-tight text-sate-ink">{{ $badge }}</p>@endif
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2"><p class="money text-lg font-semibold"><span class="marker px-1">@include('partials.price')</span></p>@include('partials.quick-add', ['addClass' => 'btn btn-line w-11 px-0 sm:w-12'])</div>
</article>
