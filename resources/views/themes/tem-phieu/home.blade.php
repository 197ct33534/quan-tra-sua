<section class="rays relative overflow-hidden border-b-2 border-ink">
    <div class="mx-auto grid max-w-7xl items-end gap-4 px-4 pt-12 lg:min-h-[38rem] lg:grid-cols-[1.2fr_1fr] lg:px-8 lg:pt-16">
        <div class="relative z-10 pb-2 lg:self-center lg:pb-16">
            <h1 class="poster-text text-[clamp(2.75rem,7.6vw,6.25rem)] leading-[1.18]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
            <p class="mono mt-5 inline-block bg-ink px-3 py-1.5 font-medium text-paper">{{ $settings->statusText() }}. Ai đến trước pha trước.</p>
            <div class="mt-6"><a href="{{ route('menu') }}" class="btn btn-go px-7 py-3 text-base">Xem thực đơn</a></div>
        </div>
        @if($hero)<a href="{{ route('products.show', $hero->slug) }}" class="relative mx-auto block w-full max-w-md lg:max-w-none" aria-label="{{ $hero->name }}"><img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="pour aspect-square w-full object-cover {{ $hero->hasCutout() ? 'lg:scale-110' : 'border-2 border-ink' }}"></a>@endif
    </div>
    @if($hero)<p class="mono relative z-10 bg-yolk px-4 py-2.5 text-center font-medium border-t-2 border-ink">{{ $isBest ? 'Tháng này bà con mua nhiều nhất' : 'Hôm nay quán mời' }}: {{ $hero->name }}, <span class="money">@include('partials.price', ['product' => $hero, 'prefix' => 'từ '])</span></p>@endif
</section>

<section class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
    <h2 class="text-center text-4xl lg:text-5xl">Thực đơn</h2>
    <ul class="mt-6 grid grid-cols-3 gap-x-2 gap-y-6 sm:grid-cols-4 lg:grid-cols-7">
        @foreach($byCategory as $category)
            @continue($category->availableProducts->isEmpty())
            <li><a href="#nhom-{{ $category->slug }}" class="tile block text-center"><img src="{{ $category->availableProducts->first()->image_url }}" alt="" width="240" height="240" loading="lazy" class="pour aspect-square w-full object-cover"><span class="mono block text-sm font-semibold uppercase leading-snug">{{ $category->name }}</span></a></li>
        @endforeach
    </ul>
</section>

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section id="nhom-{{ $category->slug }}" class="tone-{{ $category->tone }} scroll-mt-20 border-t-2 border-ink {{ $loop->odd ? 'bg-tone' : '' }}">
        <div class="mx-auto max-w-7xl px-4 py-10 lg:px-8 lg:py-14">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-1"><h2 class="text-3xl lg:text-5xl">{{ $category->name }}</h2><a href="{{ route('menu', ['category' => $category->slug]) }}" class="link py-2">Xem {{ $category->availableProducts->count() }} món</a></div>
            <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endforeach
@include('themes.receive')
