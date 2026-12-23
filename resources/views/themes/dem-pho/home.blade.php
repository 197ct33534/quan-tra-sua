<section class="grid border-b border-edge lg:min-h-[40rem] lg:grid-cols-[1fr_1.15fr]">
    <div class="order-2 flex items-center px-4 py-12 lg:order-1 lg:pl-[max(2rem,calc((100vw-80rem)/2+2rem))]">
        <div class="w-full max-w-xl">
            <h1 class="text-[clamp(3.25rem,7vw,6rem)] leading-[1.02]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
            <p class="mt-5 max-w-md text-lg">{{ $settings->statusText() }}. Chọn món trước ở đây, giao tận nơi hoặc ghé quán lấy.</p>
            <div class="mt-7 flex flex-wrap gap-3">
                <a href="{{ route('menu') }}" class="btn btn-go px-7 py-3 text-lg">Đặt món</a>
                <a href="#to-menu" class="btn border-[#d39a69] px-7 py-3 text-lg text-[#edbd93] hover:bg-[#d39a6926]">Xem tờ menu</a>
            </div>
        </div>
    </div>
    <div class="nightshot order-1 min-h-72 lg:order-2" role="img" aria-label="Phin cà phê đang nhỏ giọt bên giỏ lá trà"></div>
</section>

@if($featured->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
        <h2 class="copper mb-7 text-4xl lg:text-5xl">{{ $isBest ? 'Khách quen hay gọi' : 'Quán gợi ý' }}</h2>
        <div class="menu-grid">
            @foreach($featured->take(6) as $product)
                @include('partials.product-card', ['tone' => $product->category->tone, 'badge' => isset($product->sold) ? 'Đã bán '.$product->sold.' phần' : null])
            @endforeach
        </div>
    </section>
@endif

<section id="to-menu" class="scroll-mt-16 border-t border-edge bg-paper">
    <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
        <h2 class="text-5xl lg:text-7xl">Thực đơn</h2>
        <div class="sheet mt-8">
            @foreach($byCategory as $category)
                @continue($category->availableProducts->isEmpty())
                <div class="mb-10">
                    <h3 class="copper border-b border-[#d39a69] pb-1 text-2xl uppercase"><a href="{{ route('menu', ['category' => $category->slug]) }}">{{ $category->name }}</a></h3>
                    <ul class="mt-2">
                        @foreach($category->availableProducts as $product)
                            <li><a href="{{ route('products.show', $product->slug) }}" class="flex min-h-11 items-center gap-2 hover:text-[#edbd93]"><span>{{ $product->name }}</span><span class="leader"></span><span class="money font-semibold">@vnd($product->price + ($product->has_options ? ($product->sizes->first()?->price ?? 0) : 0))</span></a></li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>
</section>
@include('themes.receive')
