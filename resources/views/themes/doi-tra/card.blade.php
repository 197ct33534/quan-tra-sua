<article class="tile flex flex-col">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="tone-{{ $tone }} bg-tone relative overflow-hidden rounded-[1.75rem]">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover">
            @if($badge ?? null)<span class="absolute left-3 top-3 rounded-full bg-sate px-3 py-1 text-sm font-semibold text-white">{{ $badge }}</span>@endif
        </div>
        <h3 class="mt-3 text-xl lg:text-2xl">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <p class="money text-lg font-bold">@include('partials.price')</p>
        @include('partials.quick-add', ['addClass' => 'btn btn-go w-11 px-0'])
    </div>
</article>
