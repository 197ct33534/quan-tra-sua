@php($cups = $byCategory->flatMap->availableProducts->where('image_style', 'cup')->reject(fn ($p) => $hero && $p->is($hero))->values())
@php($cups = collect([$hero?->image_style === 'cup' ? $hero : null])->concat($featured->where('image_style', 'cup'))->concat($cups)->filter()->unique('id')->values())
@php($float = $cups->filter->hasCutout()->take(2)->values())
@php($framed = $float->count() < 2)
@php($cups = $framed ? $cups : $float)
<section class="relative overflow-hidden bg-[#b5002c] text-white">
    <div class="relative z-10 mx-auto flex max-w-2xl flex-col items-center px-6 pb-64 pt-14 text-center sm:pb-72 lg:min-h-[42rem] lg:max-w-xl lg:justify-center lg:py-20">
        <h1 class="text-[clamp(2.75rem,6.4vw,5rem)] leading-[1.12]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
        <p class="mt-5 max-w-md text-lg">{{ $settings->statusText() }}. Chỉnh vị theo ý bạn, giao tận nơi hoặc ghé quán lấy.</p>
        <a href="{{ route('menu') }}" class="btn mt-7 bg-white px-7 py-3 text-lg text-[#b5002c] hover:bg-[#ffe9ec]">Xem thực đơn <x-icon name="arrow" /></a>
    </div>
    @if($cups->get(0))<img src="{{ $cups[0]->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="absolute {{ $framed ? 'bottom-0 left-[6%] h-56 w-[40%] rounded-t-full object-cover sm:h-64 lg:h-[34rem] lg:w-[24%]' : '-bottom-20 -left-28 w-[22rem] rotate-12 sm:w-96 lg:-bottom-24 lg:-left-40 lg:w-[46rem] xl:-left-24' }}">@endif
    @if($cups->get(1))<img src="{{ $cups[1]->image_url }}" alt="" width="1024" height="1024" class="absolute {{ $framed ? 'bottom-0 right-[6%] h-56 w-[40%] rounded-t-full object-cover sm:h-64 lg:h-[34rem] lg:w-[24%]' : '-bottom-20 -right-28 w-[22rem] -rotate-12 sm:w-96 lg:-bottom-24 lg:-right-40 lg:w-[46rem] xl:-right-24' }}">@endif
</section>

@if($featured->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-14 lg:px-8 lg:py-20">
        <h2 class="mb-8 text-center text-4xl lg:text-5xl">{{ $isBest ? 'Khách gọi nhiều tháng này' : 'Quán gợi ý' }}</h2>
        <div class="rail">
            @foreach($featured as $product)
                @include('partials.product-card', ['tone' => $product->category->tone, 'badge' => isset($product->sold) ? 'Đã bán '.$product->sold : null])
            @endforeach
        </div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="border-t border-edge {{ $loop->odd ? 'bg-paper' : '' }}">
        <div class="mx-auto max-w-7xl px-4 py-14 lg:px-8 lg:py-16">
            <div class="mx-auto mb-8 max-w-xl text-center">
                <h2 class="text-4xl text-sate lg:text-5xl">{{ $category->name }}</h2>
                @if($category->description)<p class="mt-3">{{ $category->description }}</p>@endif
                <a href="{{ route('menu', ['category' => $category->slug]) }}" class="link mt-1 inline-block py-2">Xem {{ $category->availableProducts->count() }} món</a>
            </div>
            <div class="menu-grid">
                @foreach($category->availableProducts->take(4) as $product)
                    @include('partials.product-card', ['tone' => $category->tone, 'badge' => null])
                @endforeach
            </div>
        </div>
    </section>
@endforeach
@include('themes.receive')
