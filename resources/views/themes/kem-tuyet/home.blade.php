@php($all = $byCategory->flatMap->availableProducts)
@php($from = $all->min(fn ($p) => $p->price + ($p->has_options ? ($p->sizes->first()?->price ?? 0) : 0)))
@php($cups = $featured->concat($all)->filter(fn ($p) => $p->has_options && $p->hasCutout())->unique('id')->take(4)->values())
<section class="snowfall relative overflow-hidden bg-sate text-white">
    <div class="drip relative z-10" aria-hidden="true"></div>
    <div class="relative z-20 mx-auto max-w-5xl px-4 pt-6 text-center lg:pt-10">
        <h1 class="text-[clamp(3.25rem,9.5vw,7.5rem)] leading-[1.02]">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
        <p class="mt-3 text-xl font-semibold">{{ $settings->statusText() }}. Ngon, mát, không lo giá.</p>
        <a href="{{ route('menu') }}" class="btn mt-5 bg-white px-8 py-3 text-xl font-bold text-[#c51119] hover:bg-[#ffecec]">Đặt món liền</a>
    </div>
    <div class="relative mx-auto h-72 max-w-6xl sm:h-80 lg:h-[23rem]">
        <span class="mound" aria-hidden="true"></span>
        @if($cups->count() === 4)
            <div class="absolute inset-x-0 -bottom-3 flex items-end justify-center" aria-hidden="true">
                @foreach($cups as $cup)<img src="{{ $cup->image_url }}" alt="" width="1024" height="1024" class="{{ $loop->first || $loop->last ? 'w-64 max-sm:hidden lg:w-72' : 'w-64 max-sm:w-56 lg:w-[23rem]' }} -mx-9 shrink-0 lg:-mx-10">@endforeach
            </div>
        @else
            <div class="absolute inset-x-0 bottom-6 flex items-end justify-center gap-3 lg:gap-8" aria-hidden="true">
                @foreach($featured->concat($all)->unique('id')->take(3) as $photo)<img src="{{ $photo->image_url }}" alt="" width="480" height="480" class="{{ $loop->iteration === 2 ? 'w-36 lg:w-72' : 'w-24 sm:w-36 lg:w-56' }} aspect-square rounded-full border-4 border-white object-cover lg:border-8">@endforeach
            </div>
        @endif
        @if($from)<p class="burst absolute -top-2 right-1 size-32 rotate-12 sm:right-6 lg:-top-24 lg:right-0 lg:size-44"><span class="text-base font-bold leading-none lg:text-xl">chỉ từ</span><span class="money text-2xl font-extrabold leading-tight lg:text-4xl">@vnd($from)</span></p>@endif
    </div>
</section>

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="mx-auto max-w-7xl px-4 py-9 lg:px-8 lg:py-12">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-1"><h2 class="text-4xl text-sate-ink lg:text-6xl">{{ $category->name }}</h2><a href="{{ route('menu', ['category' => $category->slug]) }}" class="btn btn-line border-sate font-bold text-sate-ink">Xem {{ $category->availableProducts->count() }} món</a></div>
        <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
    </section>
@endforeach
@include('themes.receive')
