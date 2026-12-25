<article class="tile tone-{{ $tone }} flex h-full flex-col rounded-xl bg-paper p-2 text-ink min-[375px]:p-3 sm:p-4">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="{{ $product->hasCutout() ? 'disc' : 'overflow-hidden rounded-xl' }} relative"><img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="pour aspect-square w-full object-cover">
            @if($badge ?? null)<span class="absolute left-0 top-0 -rotate-6 rounded-full bg-[#19b892] px-3 py-1 text-sm font-bold text-[#1c0633]">{{ $badge }}</span>@endif</div>
        <h3 class="mt-2 text-lg leading-snug sm:text-xl">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-2"><p class="money text-lg font-bold">@include('partials.price')</p>@include('partials.quick-add', ['addClass' => 'btn btn-go w-11 px-0'])</div>
</article>
