<article class="tile tone-{{ $tone }} flex h-full flex-col rounded-xl bg-paper p-2.5 pb-3">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="relative"><div class="bg-tone overflow-hidden rounded-lg"><img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover"></div>
            <p class="pricetag money">@include('partials.price')</p>
            @if($badge ?? null)<span class="absolute right-2 top-2 rounded-full bg-sate px-2.5 py-0.5 text-sm font-bold text-white">{{ $badge }}</span>@endif</div>
        <h3 class="mt-3 px-1 text-xl leading-tight">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 px-1 text-base leading-snug text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-2.5">@include('partials.quick-add', ['addClass' => 'btn btn-go w-full font-bold', 'addText' => 'Thêm'])</div>
</article>
