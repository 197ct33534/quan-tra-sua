<section class="mx-auto grid max-w-7xl items-center gap-6 px-4 py-8 lg:grid-cols-[1.1fr_1fr] lg:px-8 lg:py-14">
    <img src="{{ asset('images/themes/doodle-sip.webp') }}" alt="Hình vẽ một bạn nhắm mắt uống trà sữa" width="900" height="900" fetchpriority="high" class="doodle mx-auto w-full max-w-sm lg:order-2 lg:max-w-none">
    <div>
        <h1 class="text-[clamp(3.25rem,8.5vw,7rem)] leading-[1.02]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
        <svg viewBox="0 0 420 26" class="mt-1 w-full max-w-md" fill="none" stroke="#d0121b" stroke-width="4" stroke-linecap="round" aria-hidden="true"><path d="M4 15c40-12 70 10 110-1s62-9 98 1 70 5 104-3 62-4 100 4"/></svg>
        <p class="mt-5 max-w-md text-lg">{{ $settings->statusText() }}. Bạn chọn, quán pha, rồi giao tận nơi hoặc bạn ghé lấy.</p>
        <a href="{{ route('menu') }}" class="btn btn-go mt-6 px-8 py-3 text-2xl">Xem thực đơn</a>
    </div>
</section>

@if($hero)
    <section class="border-t-2 border-ink">
        <div class="tone-{{ $hero->category->tone }} mx-auto grid max-w-7xl items-center gap-6 px-4 py-12 lg:grid-cols-[1fr_1.2fr] lg:px-8 lg:py-16">
            <a href="{{ route('products.show', $hero->slug) }}" class="blob mx-auto block w-full max-w-md" tabindex="-1" aria-hidden="true"><img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" loading="lazy" class="pour aspect-square w-full object-cover {{ $hero->hasCutout() ? '' : 'wob' }}"></a>
            <div class="relative">
                <svg viewBox="0 0 160 70" class="mb-2 w-32 max-lg:hidden" fill="none" stroke="#111" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M152 12C118 2 92 22 104 36s30 0 18-12S66 18 10 52"/><path d="m28 34-18 18 25 5"/></svg>
                <h2 class="text-5xl leading-none lg:text-7xl">{{ $hero->name }}</h2>
                <p class="mt-4 max-w-md text-lg">{{ $hero->description }}@if($isBest) 30 ngày qua bán được <span class="marker px-1 font-semibold">{{ $hero->sold }} phần</span>, nhiều nhất quán.@endif</p>
                <a href="{{ route('products.show', $hero->slug) }}" class="btn btn-line mt-6 px-7 py-3 text-2xl">Lấy món này, <span class="money">@include('partials.price', ['product' => $hero, 'prefix' => 'từ '])</span></a>
            </div>
        </div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="border-t-2 border-ink">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
            <div class="mb-6 flex items-end justify-between gap-6">
                <div class="tone-{{ $category->tone }}"><h2 class="text-5xl lg:text-6xl"><span class="marker px-1" style="--mark: var(--tone)">{{ $category->name }}</span></h2>
                    @if($category->description)<p class="mt-3 max-w-lg">{{ $category->description }}</p>@endif
                    <a href="{{ route('menu', ['category' => $category->slug]) }}" class="link mt-1 inline-block py-2">Xem {{ $category->availableProducts->count() }} món</a></div>
                @if($loop->index === 1)<img src="{{ asset('images/themes/doodle-ride.webp') }}" alt="" width="900" height="600" loading="lazy" class="doodle -my-6 hidden w-72 sm:block lg:w-96">@endif
                @if($loop->index === 4)<img src="{{ asset('images/themes/doodle-nap.webp') }}" alt="" width="900" height="600" loading="lazy" class="doodle -my-6 hidden w-72 sm:block lg:w-96">@endif
            </div>
            <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endforeach
@include('themes.receive')
