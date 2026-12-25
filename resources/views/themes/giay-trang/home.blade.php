<section class="mx-auto flex max-w-7xl flex-col items-center px-4 pb-14 pt-10 text-center lg:px-8 lg:pb-24 lg:pt-16">
    @if($hero)
        <a href="{{ route('products.show', $hero->slug) }}" class="halo block w-full max-w-[min(30rem,62svh)]" aria-label="{{ $hero->name }}"><img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="pour aspect-square w-full {{ $hero->hasCutout() ? 'scale-90' : '' }} object-cover"></a>
    @endif
    <h1 class="mt-8 max-w-3xl text-[clamp(2rem,4.6vw,3.75rem)] leading-tight">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
    @if($hero)<p class="mt-3 text-ink-soft">{{ $isBest ? 'Gọi nhiều nhất tháng này' : 'Quán gợi ý' }}: {{ $hero->name }}, <span class="money">@include('partials.price', ['product' => $hero, 'prefix' => 'từ '])</span></p>@endif
    <a href="{{ route('menu') }}" class="btn btn-line mt-7 px-8 py-3">Xem thực đơn</a>
</section>

<section class="border-t border-edge">
    <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-20">
        <h2 class="text-center text-2xl lg:text-3xl">Bạn muốn uống gì, ăn gì?</h2>
        <ul class="mt-8 flex flex-wrap justify-center gap-x-4 gap-y-6 lg:gap-x-8">
            @foreach($byCategory as $category)
                @continue($category->availableProducts->isEmpty())
                <li class="w-24 text-center lg:w-32"><a href="{{ route('menu', ['category' => $category->slug]) }}" class="block"><div class="halo tone-{{ $category->tone }} bg-tone"><img src="{{ $category->availableProducts->first()->image_url }}" alt="" width="160" height="160" loading="lazy" class="aspect-square w-full object-cover"></div><span class="mt-3 block text-sm leading-snug lg:text-base">{{ $category->name }}</span></a></li>
            @endforeach
        </ul>
    </div>
</section>

@if($rest->isNotEmpty())
    <section class="border-t border-edge">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-20">
            <h2 class="mb-10 text-center text-2xl lg:text-3xl">{{ $isBest ? 'Khách cũng hay gọi' : 'Thử thêm món khác' }}</h2>
            <div class="menu-grid">@foreach($rest as $product)@include('partials.product-card', ['tone' => $product->category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="border-t border-edge">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-20">
            <div class="mb-10 flex items-baseline justify-between gap-4"><h2 class="text-2xl lg:text-3xl">{{ $category->name }}</h2><a href="{{ route('menu', ['category' => $category->slug]) }}" class="link shrink-0 py-2">Cả {{ $category->availableProducts->count() }} món</a></div>
            <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endforeach
@include('themes.receive')
