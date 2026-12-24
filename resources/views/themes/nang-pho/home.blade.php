@php($cups = $featured->concat($byCategory->flatMap->availableProducts)->filter(fn ($p) => $p->has_options && $p->hasCutout())->unique('id')->take(3)->values())
<section class="street overflow-hidden">
    <div class="relative mx-auto flex min-h-[38rem] max-w-7xl flex-col px-4 pt-10 lg:min-h-[44rem] lg:justify-center lg:px-8 lg:pb-32">
        <div class="relative z-10 max-w-xl">
            <h1 class="text-[clamp(2.75rem,6.6vw,5.75rem)] leading-[1.1] text-[#1d1612]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
            <p class="mt-5 max-w-sm text-lg font-medium text-[#1d1612]">{{ $settings->statusText() }}. Đặt trước cho khỏi đợi, ghé lấy hoặc nhận tận nhà.</p>
            <a href="{{ route('menu') }}" class="btn mt-6 bg-[#1d1612] px-7 py-3 text-lg text-white hover:bg-[#3b2e25]">Xem thực đơn <x-icon name="arrow" /></a>
        </div>
        @if($cups->count() === 3)
            <div class="pointer-events-none absolute inset-x-0 bottom-0 mx-auto h-[19rem] max-w-7xl sm:h-96 lg:h-[36rem]" aria-hidden="true">
                <img src="{{ $cups[1]->image_url }}" alt="" width="1024" height="1024" class="absolute bottom-2 -left-14 w-56 sm:left-4 sm:w-80 lg:bottom-6 lg:left-[41%] lg:w-[25rem]">
                <img src="{{ $cups[2]->image_url }}" alt="" width="1024" height="1024" class="absolute bottom-2 -right-14 w-56 sm:right-4 sm:w-80 lg:bottom-6 lg:right-[-5%] lg:w-[25rem]">
                <img src="{{ $cups[0]->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="absolute -bottom-6 left-1/2 w-72 -translate-x-1/2 sm:w-[26rem] lg:-bottom-8 lg:left-auto lg:right-[10%] lg:w-[33rem] lg:translate-x-0">
            </div>
        @elseif($hero)
            <img src="{{ $hero->image_url }}" alt="{{ $hero->name }}" width="1024" height="1024" fetchpriority="high" class="mx-auto mb-8 mt-8 aspect-square w-64 rotate-2 border-8 border-white object-cover shadow-xl lg:absolute lg:bottom-14 lg:right-20 lg:m-0 lg:w-[27rem]">
        @endif
    </div>
</section>

@if($featured->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-20">
        <h2 class="mb-7 text-3xl lg:text-5xl">{{ $isBest ? 'Khách quay lại vì mấy món này' : 'Quán gợi ý' }}</h2>
        <div class="menu-grid">@foreach($featured->take(4) as $product)@include('partials.product-card', ['tone' => $product->category->tone, 'badge' => isset($product->sold) ? 'Bán chạy' : null])@endforeach</div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="border-t border-edge">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
            <div class="mb-7 flex flex-wrap items-end justify-between gap-x-8 gap-y-2"><div><h2 class="text-3xl lg:text-5xl">{{ $category->name }}</h2>@if($category->description)<p class="mt-2 max-w-lg text-lg text-ink-soft">{{ $category->description }}</p>@endif</div><a href="{{ route('menu', ['category' => $category->slug]) }}" class="btn btn-line">Xem {{ $category->availableProducts->count() }} món</a></div>
            <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endforeach
@include('themes.receive')
