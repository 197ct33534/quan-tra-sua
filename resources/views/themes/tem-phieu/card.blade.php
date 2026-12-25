<article class="tile stamp tone-{{ $tone }} flex h-full flex-col">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="bg-tone relative overflow-hidden border-2 border-ink">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover">
            <span class="money mono absolute right-0 top-0 bg-ink px-2 py-1 text-sm font-semibold text-paper">@include('partials.price')</span>
            @if($badge ?? null)<span class="mono absolute bottom-0 left-0 bg-sate px-2 py-0.5 text-sm font-semibold text-white">{{ $badge }}</span>@endif
        </div>
        <h3 class="mt-3 text-base leading-snug sm:text-lg">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-3">@include('partials.quick-add', ['addClass' => 'btn btn-line w-full px-2', 'addText' => 'Thêm'])</div>
</article>
