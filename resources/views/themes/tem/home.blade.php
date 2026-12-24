@if($hero)
    @php($size = $hero->has_options ? $hero->sizes->first() : null)
    <section class="tone-{{ $hero->category->tone }} bg-tone overflow-hidden border-b-(length:--stroke) border-edge">
        <div class="mx-auto grid max-w-7xl grid-cols-1 items-center px-4 md:grid-cols-[1.15fr_1fr] lg:px-8">
            <div class="relative z-10 pt-6 md:py-12 lg:py-14">
                <p class="font-semibold lg:text-lg">{{ $isBest ? 'Bán chạy nhất 30 ngày qua, '.$hero->sold.' phần' : 'Món quán gợi ý hôm nay' }}</p>
                <h1 class="mt-3 text-[clamp(2.25rem,6vw,4.75rem)] leading-[1.08] tracking-[-0.035em]">{{ $hero->name }}</h1>
                <p class="mt-4 max-w-md sm:text-lg">{{ $hero->description }}</p>
                <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 lg:mt-7">
                    <a href="{{ route('products.show', $hero->slug) }}" class="btn btn-go px-4 text-lg sm:px-6">Chọn món · <span class="money">@vnd($hero->price + ($size?->price ?? 0))</span></a>
                    <a href="{{ route('menu') }}" class="link py-2 text-lg">Xem cả thực đơn</a>
                </div>
            </div>
            <a href="{{ route('products.show', $hero->slug) }}" class="relative mx-auto block w-full max-w-sm pb-8 md:max-w-none md:pb-12 lg:pb-0" tabindex="-1" aria-hidden="true">
                <img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="pour aspect-square w-full object-cover lg:max-h-[27rem] lg:object-contain">
                <x-tem class="relative -mt-20 w-56 -rotate-3 md:absolute md:bottom-0 md:left-5 md:mt-0 lg:bottom-14 lg:-left-6 lg:w-64" :tone="'yolk'" :name="$hero->name" corner="1/1"
                       :line="\App\Models\OrderItem::variantLine($hero->has_options ? ['size' => $size?->code, 'sugar' => 100, 'ice' => 100] : ['spice' => 'none'])" />
            </a>
        </div>
    </section>
@else
    <section class="bg-taro border-b-(length:--stroke) border-edge px-4 py-24 text-center">
        <h1 class="text-5xl">{{ $shop['name'] }}</h1>
        <p class="mt-4 text-lg">Quán đang chuẩn bị thực đơn, bạn quay lại sau nhé.</p>
    </section>
@endif

@if($rest->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-10">
        <h2 class="text-3xl lg:text-4xl">{{ $isBest ? 'Khách cũng hay gọi' : 'Thử thêm món khác' }}</h2>
        <div class="menu-grid mt-6">
            @foreach($rest as $product)
                @include('partials.product-card', ['badge' => isset($product->sold) ? 'Bán chạy' : null])
            @endforeach
        </div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="band tone-{{ $category->tone }} bg-tone border-t-(length:--stroke) border-edge">
        <div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-10">
            <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-2">
                <div>
                    <h2 class="text-4xl lg:text-4xl">{{ $category->name }}</h2>
                    @if($category->description)<p class="mt-2 max-w-lg text-lg">{{ $category->description }}</p>@endif
                </div>
                <a href="{{ route('menu', ['category' => $category->slug]) }}" class="link py-2">Xem {{ $category->availableProducts->count() }} món</a>
            </div>
            <div class="menu-grid mt-4">
                @foreach($category->availableProducts->take(4) as $product)
                    @include('partials.product-card', ['tone' => $category->tone, 'badge' => null])
                @endforeach
            </div>
        </div>
    </section>
@endforeach

@include('themes.receive')
