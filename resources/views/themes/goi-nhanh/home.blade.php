<div class="mx-auto max-w-6xl space-y-9 px-4 py-6 lg:px-8 lg:py-10">
    <section class="grid gap-4 lg:grid-cols-[1.6fr_1fr]">
        <div class="relative overflow-hidden rounded-[1.75rem] bg-sate text-white">
            <div class="relative z-10 max-w-[62%] p-6 lg:p-10">
                <h1 class="text-3xl leading-tight sm:text-4xl lg:text-5xl">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
                @if($hero)
                    <p class="mt-3 font-medium">{{ $isBest ? 'Bán chạy tháng này' : 'Gợi ý hôm nay' }}: {{ $hero->name }}, <span class="money">@include('partials.price', ['product' => $hero, 'prefix' => 'từ '])</span></p>
                    <a href="{{ route('products.show', $hero->slug) }}" class="btn mt-5 bg-white font-bold text-[#a33f08] hover:bg-[#fff1e8]">Gọi ngay</a>
                @endif
            </div>
            @if($hero)<img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="absolute {{ $hero->hasCutout() ? '-bottom-10 -right-12 w-60 sm:w-80 lg:-bottom-16 lg:w-[25rem]' : 'inset-y-0 right-0 h-full w-[36%] object-cover' }}">@endif
        </div>
        <div class="sheetcard flex flex-col justify-center gap-4 p-5">
            <form action="{{ route('menu') }}" method="GET" role="search" class="flex gap-2"><label class="sr-only" for="home-q">Tìm món</label><input type="search" name="q" id="home-q" placeholder="Bạn thèm món gì?" class="field"><button class="btn btn-go w-11 shrink-0 px-0" aria-label="Tìm"><x-icon name="search" /></button></form>
            <dl class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-taro p-3"><dt class="flex items-center gap-2 font-bold"><x-icon name="truck" />Giao hàng</dt><dd class="mt-1 text-sm">Phí @vnd($shop['shipping_fee']), miễn phí từ @vnd($shop['free_shipping_from'])</dd></div>
                <div class="rounded-2xl bg-matcha p-3"><dt class="flex items-center gap-2 font-bold"><x-icon name="store" />Đến lấy</dt><dd class="mt-1 text-sm">{{ $shop['address'] ?: 'Đặt trước, khỏi xếp hàng' }}</dd></div>
            </dl>
        </div>
    </section>

    <nav aria-label="Nhóm món" class="-mx-4 flex gap-3 overflow-x-auto px-4 [scrollbar-width:none] lg:mx-0 lg:justify-between lg:px-0">
        @foreach($byCategory as $category)
            @continue($category->availableProducts->isEmpty())
            <a href="#nhom-{{ $category->slug }}" class="tile w-20 shrink-0 text-center lg:w-28"><span class="tone-{{ $category->tone }} bg-tone mx-auto block size-16 overflow-hidden rounded-full lg:size-20"><img src="{{ $category->availableProducts->first()->image_url }}" alt="" width="160" height="160" loading="lazy" class="pour size-full object-cover"></span><span class="mt-2 block text-sm font-semibold leading-tight">{{ $category->name }}</span></a>
        @endforeach
    </nav>

    @if($featured->isNotEmpty())
        <section>
            <h2 class="mb-4 text-2xl">{{ $isBest ? 'Đang được gọi nhiều' : 'Quán gợi ý' }}</h2>
            <div class="menu-grid">@foreach($featured->take(6) as $product)@include('partials.product-card', ['tone' => $product->category->tone, 'badge' => isset($product->sold) ? 'Đã bán '.$product->sold.' phần' : null])@endforeach</div>
        </section>
    @endif

    @foreach($byCategory as $category)
        @continue($category->availableProducts->isEmpty())
        <section id="nhom-{{ $category->slug }}" class="scroll-mt-20">
            <div class="mb-4 flex items-baseline justify-between gap-4"><h2 class="text-2xl">{{ $category->name }}</h2><a href="{{ route('menu', ['category' => $category->slug]) }}" class="shrink-0 py-2 font-semibold text-sate-ink hover:underline">Xem {{ $category->availableProducts->count() }} món</a></div>
            <div class="menu-grid">@foreach($category->availableProducts->take(6) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </section>
    @endforeach
</div>
