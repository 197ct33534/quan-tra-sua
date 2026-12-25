@php($clear = $product->hasCutout())
<article class="tile street-product tone-{{ $tone }} flex flex-col">
    <a href="{{ route('products.show', $product->slug) }}" class="block grow">
        <div class="scene {{ match ($product->image_style) { 'cup' => $tone === 'matcha' || $tone === 'yolk' ? 'green' : '', 'plate' => 'top', default => 'plain' } }}">
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="480" height="480" loading="lazy" class="{{ match ($clear ? $product->image_style : 'default') { 'cup' => 'aspect-square w-full scale-110', 'plate' => 'top-0 my-auto aspect-square w-full', default => 'h-full w-full object-cover' } }}">
            @if($badge ?? null)<span class="ribbon">{{ $badge }}</span>@endif
        </div>
        <h3 class="mt-3 text-base leading-snug lg:text-lg">{{ $product->name }}</h3>
        <p class="mt-1 line-clamp-2 text-sm text-ink-soft">{{ $product->description }}</p>
    </a>
    <div class="mt-2 flex flex-wrap items-center justify-between gap-1">
        <p class="money font-bold text-sate">@include('partials.price')
            @if($priceNote)<small class="block text-xs font-medium whitespace-normal text-ink-soft">{{ $priceNote }}</small>@endif
        </p>
        <div class="flex items-center gap-2">
            @if($customizable)
                <a href="{{ route('products.show', $product->slug) }}" class="link py-3 text-sm" aria-label="Tùy chọn {{ $product->name }}">Tùy chọn</a>
            @endif
            @include('partials.quick-add', ['addClass' => 'btn btn-go w-11 rounded-full px-0'])
        </div>
    </div>
</article>
