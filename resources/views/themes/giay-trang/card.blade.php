<article class="tile tone-{{ $tone }} flex flex-col text-center">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="halo bg-tone"><img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover"></div>
        <h3 class="mt-4 text-lg">{{ $product->name }}</h3>
        @if($badge ?? null)<p class="text-sm text-ink-soft">{{ $badge }}</p>@endif
    </a>
    <div class="mt-1 flex flex-wrap items-center justify-center gap-1"><p class="money">@include('partials.price')</p>@include('partials.quick-add', ['addClass' => 'btn w-11 px-0 hover:bg-ink hover:text-paper'])</div>
</article>
