<section class="hills">
    <div class="relative mx-auto w-full max-w-7xl px-4 pb-14 pt-28 lg:px-8 lg:pb-20">
        <h1 class="max-w-4xl text-[clamp(3rem,8vw,6.5rem)] leading-[1.02]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
        <p class="mt-5 max-w-md text-lg">{{ $settings->statusText() }}. Giao miễn phí cho đơn từ @vnd($shop['free_shipping_from']).</p>
        <a href="{{ route('menu') }}" class="btn mt-7 bg-[#fbf5e3] px-7 py-3 text-lg text-[#0c4a2a] hover:bg-white">Xem thực đơn <x-icon name="arrow" /></a>
    </div>
</section>

@if($hero)
    <section class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-14 lg:grid-cols-[1.3fr_1fr] lg:px-8 lg:py-24">
        <div>
            <h2 class="text-[clamp(2.25rem,5.2vw,4.5rem)] leading-[1.12] text-[#0c5a31]">{{ $isBest ? 'Tháng này khách' : 'Hôm nay quán' }} <span class="leafpill" aria-hidden="true"></span> {{ $isBest ? 'gọi nhiều nhất' : 'mời bạn' }} <span class="text-[#5c7a0a]">{{ $hero->name }}.</span></h2>
            <p class="mt-6 max-w-md text-lg">{{ $hero->description }}@if($isBest) Đã bán {{ $hero->sold }} phần trong 30 ngày.@endif</p>
            <a href="{{ route('products.show', $hero->slug) }}" class="btn btn-go mt-6 px-7 text-lg">Chọn món này, <span class="money">@include('partials.price', ['product' => $hero, 'prefix' => 'từ '])</span></a>
        </div>
        <a href="{{ route('products.show', $hero->slug) }}" class="block overflow-hidden rounded-[2.5rem] bg-yolk" tabindex="-1" aria-hidden="true"><img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" class="pour aspect-square w-full object-cover"></a>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="border-t border-edge">
        <div class="mx-auto grid max-w-7xl gap-6 px-4 py-12 lg:grid-cols-[1fr_3fr] lg:gap-10 lg:px-8 lg:py-16">
            <div class="lg:sticky lg:top-24 lg:self-start">
                <h2 class="text-4xl lg:text-5xl">{{ $category->name }}</h2>
                @if($category->description)<p class="mt-3 max-w-sm">{{ $category->description }}</p>@endif
                <a href="{{ route('menu', ['category' => $category->slug]) }}" class="link mt-3 inline-block py-2">Xem {{ $category->availableProducts->count() }} món</a>
            </div>
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 lg:grid-cols-3">
                @foreach($category->availableProducts->take($loop->first ? 6 : 3) as $product)
                    <div class="{{ $loop->index === 2 && $loop->count === 3 ? 'max-lg:hidden' : '' }}">@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])</div>
                @endforeach
            </div>
        </div>
    </section>
@endforeach
@include('themes.receive')
