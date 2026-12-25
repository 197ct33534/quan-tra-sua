<article class="tile tone-{{ $tone }} flex h-full flex-col text-center">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="pillar relative overflow-hidden pt-8">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full scale-110 object-cover">
            @if($badge ?? null)<span class="absolute inset-x-0 top-4 text-sm font-semibold text-sate-ink">{{ $badge }}</span>@endif
        </div>
        <h3 class="mt-4 px-1 text-lg lg:text-xl">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 px-1 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <p class="money mt-2 font-semibold">@include('partials.price')</p>
    <div class="mt-2 flex justify-center">@include('partials.quick-add', ['addClass' => 'btn border-sate bg-paper px-5 text-sate hover:bg-sate hover:text-white', 'addText' => 'Thêm'])</div>
</article>
