@extends('layouts.app')

@section('title', $product->name)
@section('og_type', 'product')
@php
    use App\Models\OrderItem;

    $shareImage = $product->image_url;
    $shareImage = str_starts_with($shareImage, 'http') ? $shareImage : url($shareImage);
    $sharePrice = number_format($product->price + ($product->has_options ? (int) $product->sizes->first()?->price : 0), 0, ',', '.').'đ';
    $tone = $product->category->tone;
    $quantity = (int) old('quantity', $item['quantity'] ?? 1);
    $chosenSize = $product->sizes->firstWhere('code', old('size', $item['size'] ?? null)) ?? $product->sizes->first();
    $chosenToppings = array_map('intval', (array) old('toppings', session()->hasOldInput() ? [] : array_column($item['toppings'] ?? [], 'id')));
    $chosen = [
        'size' => $product->has_options ? $chosenSize?->code : null,
        'sugar' => $product->has_options ? (int) old('sugar', $item['sugar'] ?? 100) : null,
        'ice' => $product->has_options ? (int) old('ice', $item['ice'] ?? 100) : null,
        'spice' => $product->has_options ? null : old('spice', $item['spice'] ?? 'none'),
        'toppings' => $toppings->whereIn('id', $chosenToppings)->values()->all(),
    ];
    $unit = $product->price + ($product->has_options ? (int) $chosenSize?->price : 0) + $toppings->whereIn('id', $chosenToppings)->sum('price');
    $canBuy = ! $product->has_options || $product->sizes->isNotEmpty();
    $action = $item ? 'Lưu thay đổi' : 'Thêm vào giỏ';
@endphp
@section('og_title', $product->name.' — '.$sharePrice)
@section('og_image', $shareImage)
@section('meta_description', $product->name.' giá '.$sharePrice.'. '.($product->description ?: 'Đặt online, giao tận nơi hoặc nhận tại quán.'))

@section('content')
<form id="product-form" action="{{ route('cart.add') }}" method="POST" class="tone-{{ $tone }}" data-product data-price="{{ (int) $product->price }}">
    @csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    @if($item)
        <input type="hidden" name="row_id" value="{{ $rowId }}">
    @endif
    <div class="grid grid-cols-1 lg:grid-cols-2">
        <div class="bg-tone lg:border-r-(length:--stroke) lg:border-edge">
            <div class="mx-auto lg:sticky lg:top-16 lg:flex lg:h-[calc(100vh-4rem)] lg:flex-col lg:items-center lg:justify-center">
                <nav class="px-4 pt-4 text-sm font-medium lg:absolute lg:left-8 lg:top-2 lg:px-0" aria-label="Đường dẫn">
                    <a href="{{ route('menu') }}" class="inline-flex min-h-11 items-center hover:underline">Thực đơn</a>
                    <span aria-hidden="true">/</span>
                    <a href="{{ route('menu', ['category' => $product->category->slug]) }}" class="inline-flex min-h-11 items-center hover:underline">{{ $product->category->name }}</a>
                </nav>
                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" width="1024" height="1024" fetchpriority="high" class="mx-auto aspect-square w-full max-w-[min(38svh,24rem)] object-cover lg:max-w-[min(100%,calc(100dvh-9rem))]">
                <x-tem live class="absolute bottom-8 left-8 hidden w-72 -rotate-2 lg:block" aria-hidden="true" :name="$product->name" :line="OrderItem::variantLine($chosen)" :tone="$tone === 'yolk' ? 'taro' : 'yolk'" :corner="'× '.$quantity" />
            </div>
        </div>

        <div class="px-4 pb-10 pt-6 lg:px-8 lg:pb-16 lg:pt-12 xl:px-12">
            <div class="mx-auto max-w-xl space-y-7">
                <div>
                    <h1 class="text-3xl sm:text-4xl lg:text-5xl">{{ $product->name }}</h1>
                    @if($product->description)<p class="mt-3 text-lg">{{ $product->description }}</p>@endif
                    @if($item)<p class="notice mt-4 bg-yolk">Bạn đang sửa món trong giỏ. Giá tính theo thực đơn hiện tại.</p>@endif
                </div>

                @if($product->has_options)
                    @if($product->sizes->isEmpty())
                        <p class="notice notice-bad">Món này chưa có kích cỡ để chọn. Bạn gọi quán giúp nhé.</p>
                    @else
                        <fieldset>
                            <legend class="label text-lg">Size</legend>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach($product->sizes as $size)
                                    <label class="opt">
                                        <input type="radio" name="size" value="{{ $size->code }}" data-fee="{{ (int) $size->price }}" @checked($chosenSize->is($size))>
                                        <span class="flex-col gap-0 px-1 py-3"><b class="font-semibold">{{ $size->label }}</b><small class="text-sm">{{ $size->price > 0 ? '+'.number_format($size->price, 0, ',', '.').'đ' : 'Giá gốc' }}</small></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <fieldset>
                        <legend class="label text-lg">Đường</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach(OrderItem::SUGAR_LEVELS as $level)
                                <label class="opt grow"><input type="radio" name="sugar" value="{{ $level }}" @checked($chosen['sugar'] === $level)><span>{{ $level === 0 ? 'Không đường' : $level.'%' }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="label text-lg">Đá</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach(OrderItem::ICE_LEVELS as $level)
                                <label class="opt grow"><input type="radio" name="ice" value="{{ $level }}" @checked($chosen['ice'] === $level)><span>{{ $level === 0 ? 'Không đá' : $level.'%' }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    @if($toppings->isNotEmpty())
                        <fieldset>
                            <legend class="label text-lg">Topping <span class="font-normal text-ink-soft">(chọn bao nhiêu cũng được)</span></legend>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                @foreach($toppings as $topping)
                                    <label class="opt"><input type="checkbox" name="toppings[]" value="{{ $topping->id }}" data-fee="{{ (int) $topping->price }}" data-name="{{ $topping->name }}" @checked(in_array($topping->id, $chosenToppings))><span class="justify-between"><b class="text-left font-semibold">{{ $topping->name }}</b><small class="money text-sm">+@vnd($topping->price)</small></span></label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                @else
                    <fieldset>
                        <legend class="label text-lg">Độ cay</legend>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach(OrderItem::SPICE_LEVELS as $code => $label)
                                <label class="opt"><input type="radio" name="spice" value="{{ $code }}" data-name="{{ $label }}" @checked($chosen['spice'] === $code)><span>{{ $label }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <div class="grid grid-cols-1 items-end gap-5 sm:grid-cols-[minmax(0,1fr)_auto] lg:block">
                    <x-tem live class="lg:hidden" :name="$product->name" :line="OrderItem::variantLine($chosen)" :tone="$tone" :corner="'× '.$quantity" :price="$unit * $quantity" />
                    <div>
                        <label class="label" for="qty">Số lượng</label>
                        <div class="flex items-center gap-1">
                            <button type="button" class="btn btn-line w-11 px-0" data-step="-1" aria-label="Bớt một"><x-icon name="minus" /></button>
                            <input type="number" name="quantity" id="qty" value="{{ $quantity }}" min="1" max="50" inputmode="numeric" class="field w-16 px-1 text-center font-bold">
                            <button type="button" class="btn btn-line w-11 px-0" data-step="1" aria-label="Thêm một"><x-icon name="plus" /></button>
                        </div>
                    </div>
                </div>

                <div class="buy-bar fixed inset-x-0 bottom-0 z-30 border-t-(length:--stroke) border-edge bg-paper p-3 lg:static lg:border-0 lg:bg-transparent lg:p-0">
                    <button class="btn btn-go w-full py-3 text-lg" @disabled(! $canBuy)>{{ $action }}, <span class="money" id="sticky-price" data-total>@vnd($unit * $quantity)</span></button>
                </div>
            </div>
        </div>
    </div>
</form>

@if($related->isNotEmpty())
    <section class="border-t-(length:--stroke) border-edge">
        <div class="mx-auto max-w-7xl px-4 py-12 lg:px-8 lg:py-16">
            <h2 class="text-3xl lg:text-4xl">Cùng nhóm {{ $product->category->name }}</h2>
            <div class="menu-grid mt-6">
                @foreach($related as $other)
                    @include('partials.product-card', ['product' => $other, 'tone' => $tone, 'badge' => null])
                @endforeach
            </div>
        </div>
    </section>
@endif
@endsection
