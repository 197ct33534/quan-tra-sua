@extends('layouts.app')

@php
    $shop = $settings->all();
    $hero = $featured->first() ?? $byCategory->flatMap->availableProducts->first();
    $isBest = $hero && isset($hero->sold);
    $rest = $featured->skip(1)->take(4);
@endphp

@section('content')
@if($hero)
    @php($size = $hero->has_options ? $hero->sizes->first() : null)
    <section class="tone-{{ $hero->category->tone }} bg-tone overflow-hidden border-b-[1.5px] border-ink">
        <div class="mx-auto grid max-w-7xl items-center px-4 lg:grid-cols-[1.15fr_1fr] lg:px-8">
            <div class="relative z-10 pt-10 lg:py-20">
                <p class="text-lg font-semibold">{{ $isBest ? 'Bán chạy nhất 30 ngày qua, '.$hero->sold.' phần' : 'Món quán gợi ý hôm nay' }}</p>
                <h1 class="mt-3 text-[clamp(2.75rem,8vw,6.25rem)] leading-[1.08] tracking-[-0.035em]">{{ $hero->name }}</h1>
                <p class="mt-5 max-w-md text-lg">{{ $hero->description }}</p>
                <div class="mt-7 flex flex-wrap items-center gap-x-6 gap-y-3">
                    <a href="{{ route('products.show', $hero->slug) }}" class="btn btn-go px-6 text-lg">Chọn món này, <span class="money">@vnd($hero->price + ($size?->price ?? 0))</span></a>
                    <a href="{{ route('menu') }}" class="link py-2 text-lg">Xem cả thực đơn</a>
                </div>
            </div>
            <a href="{{ route('products.show', $hero->slug) }}" class="relative mx-auto block w-full max-w-md lg:max-w-none" tabindex="-1" aria-hidden="true">
                <img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="pour aspect-square w-full object-cover lg:scale-110">
                <x-tem class="absolute bottom-6 left-0 w-56 -rotate-3 sm:w-64 lg:bottom-14 lg:-left-10" :tone="'yolk'" :name="$hero->name" corner="1/1"
                       :line="\App\Models\OrderItem::variantLine($hero->has_options ? ['size' => $size?->code, 'sugar' => 100, 'ice' => 100] : ['spice' => 'none'])" />
            </a>
        </div>
    </section>
@else
    <section class="bg-taro border-b-[1.5px] border-ink px-4 py-24 text-center">
        <h1 class="text-5xl">{{ $shop['name'] }}</h1>
        <p class="mt-4 text-lg">Quán đang chuẩn bị thực đơn, bạn quay lại sau nhé.</p>
    </section>
@endif

@if($rest->isNotEmpty())
    <section class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
        <h2 class="text-3xl lg:text-4xl">{{ $isBest ? 'Khách cũng hay gọi' : 'Thử thêm món khác' }}</h2>
        <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-5">
            @foreach($rest as $product)
                @include('partials.product-card', ['badge' => isset($product->sold) ? 'Bán chạy' : null])
            @endforeach
        </div>
    </section>
@endif

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="tone-{{ $category->tone }} bg-tone border-t-[1.5px] border-ink">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
            <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-2">
                <div>
                    <h2 class="text-4xl lg:text-6xl">{{ $category->name }}</h2>
                    @if($category->description)<p class="mt-2 max-w-lg text-lg">{{ $category->description }}</p>@endif
                </div>
                <a href="{{ route('menu', ['category' => $category->slug]) }}" class="link py-2">Xem {{ $category->availableProducts->count() }} món</a>
            </div>
            <div class="-mx-3 mt-4 grid grid-cols-2 gap-y-4 lg:grid-cols-4">
                @foreach($category->availableProducts->take(4) as $product)
                    @include('partials.product-card', ['tone' => $category->tone, 'badge' => null])
                @endforeach
            </div>
        </div>
    </section>
@endforeach

<section class="border-t-[1.5px] border-ink bg-paper">
    <div class="mx-auto grid max-w-7xl gap-8 px-4 py-12 lg:grid-cols-[1fr_1.4fr] lg:px-8 lg:py-16">
        <h2 class="text-3xl lg:text-4xl">Nhận món thế nào?</h2>
        <dl class="grid gap-6 sm:grid-cols-2">
            <div>
                <dt class="flex items-center gap-2 text-lg font-bold"><x-icon name="truck" class="size-6 shrink-0" />Giao tận nơi</dt>
                <dd class="mt-1">Phí giao @vnd($shop['shipping_fee']). Đơn từ @vnd($shop['free_shipping_from']) quán giao miễn phí.</dd>
            </div>
            <div>
                <dt class="flex items-center gap-2 text-lg font-bold"><x-icon name="store" class="size-6 shrink-0" />Tự ghé lấy</dt>
                <dd class="mt-1">Đặt trước, khỏi xếp hàng.@if($shop['address']) Quán ở {{ $shop['address'] }}.@endif</dd>
            </div>
        </dl>
    </div>
</section>
@endsection
