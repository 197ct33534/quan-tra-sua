@extends('layouts.app')

@section('title', $product->name)
@section('og_type', 'product')
@php
    use App\Models\OrderItem;

    $shareImage = $product->image_url;
    $shareImage = str_starts_with($shareImage, 'http') ? $shareImage : url($shareImage);
    $sharePrice = $product->priceLabel();
    $tone = $product->category->tone;
    $quantity = (int) old('quantity', $item['quantity'] ?? 1);
    $blocked = $product->blockedGroup();
    // Nhóm không còn gì để bán thì không hỏi.
    $groups = $product->optionGroups->filter(fn ($group) => $group->availableOptions()->isNotEmpty());
    // Form vừa báo lỗi hoặc đang sửa món: giữ đúng những gì khách đã chọn, chỗ thiếu để trống chứ không điền mặc định.
    $chosenIds = match (true) {
        old('product_id') == $product->id => array_map('intval', array_filter(Arr::flatten((array) old('options')), is_scalar(...))),
        $item !== null => array_column($item['options'] ?? [], 'id'),
        default => array_column($product->defaultSelection(), 'id'),
    };
    $chosen = $groups->flatMap(fn ($group) => $group->availableOptions()->whereIn('id', $chosenIds)->map->snapshot($group))->all();
    $line = OrderItem::variantLine(['options' => $chosen]);
    $unit = $product->price + array_sum(array_column($chosen, 'price'));
    // Nhóm bắt buộc khách chưa chọn: cộng mức thấp nhất và ghi "từ", để nút không hiện mức giá không ai mua được.
    $open = $groups->filter(fn ($group) => $group->is_required && $group->availableOptions()->whereIn('id', $chosenIds)->isEmpty());
    $unit += $open->sum(fn ($group) => $group->availableOptions()->min('price'));
    $from = $open->isNotEmpty() ? 'từ ' : '';
    $action = $item ? 'Lưu thay đổi' : 'Thêm vào giỏ';
    $hint = fn ($group) => match (true) {
        ! $group->is_multiple => null,
        $group->is_required && $group->max_select === 1 => '(chọn 1)',
        $group->is_required && $group->max_select => "(chọn 1 đến {$group->max_select})",
        $group->is_required => '(chọn ít nhất 1)',
        (bool) $group->max_select => "(tối đa {$group->max_select})",
        default => '(chọn bao nhiêu cũng được)',
    };
@endphp
@section('og_title', $product->name.' — '.$sharePrice)
@section('og_image', $shareImage)
@section('meta_description', $product->name.' giá '.$product->priceLabel('từ ').'. '.($product->description ?: 'Đặt online, giao tận nơi hoặc nhận tại quán.'))

@section('content')
<form id="product-form" action="{{ route('cart.add') }}" method="POST" class="tone-{{ $tone }}" data-product data-price="{{ (int) $product->price }}">
    @csrf
    <input type="hidden" name="product_id" value="{{ $product->id }}">
    <input type="hidden" name="menu" value="{{ $product->pageDigest() }}" autocomplete="off">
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
                <x-tem :live="$groups->isNotEmpty()" class="absolute bottom-8 left-8 hidden w-72 -rotate-2 lg:block" aria-hidden="true" :name="$product->name" :line="$line" :tone="$tone === 'yolk' ? 'taro' : 'yolk'" :corner="'× '.$quantity" />
            </div>
        </div>

        <div class="px-4 pb-10 pt-6 lg:px-8 lg:pb-16 lg:pt-12 xl:px-12">
            <div class="mx-auto max-w-xl space-y-7">
                <div>
                    <h1 class="text-3xl sm:text-4xl lg:text-5xl">{{ $product->name }}</h1>
                    @if($product->description)<p class="mt-3 text-lg">{{ $product->description }}</p>@endif
                    @if($item)<p class="notice mt-4 bg-yolk">Bạn đang sửa món trong giỏ. Giá tính theo thực đơn hiện tại.</p>@endif
                </div>

                @if($blocked)
                    <p class="notice notice-bad">Món này tạm chưa có lựa chọn cho {{ $blocked->name }}. Bạn gọi quán giúp nhé.</p>
                @endif
                @foreach($groups as $group)
                    @php($options = $group->availableOptions())
                    @php($paid = $options->max('price') > 0)
                    {{-- Tên dài và chẵn số ô (độ cay) thì xếp hai cột đều nhau, tên ngắn (100%, 70%) thì dàn một hàng. --}}
                    @php($pairs = ! $paid && $group->is_required && $options->count() % 2 === 0 && $options->min(fn ($option) => mb_strlen($option->name)) >= 5)
                    <fieldset data-group="{{ $group->name }}" @if($group->is_required) data-required @endif @if($group->is_multiple) data-multiple data-max="{{ $group->max_select }}" @endif>
                        <legend class="label text-lg wrap-anywhere">{{ $group->name }}@if($text = $hint($group)) <span class="font-normal text-ink-soft">{{ $text }}</span>@endif</legend>
                        @if($group->is_multiple)
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                                @foreach($options as $option)
                                    <label class="opt"><input type="checkbox" name="options[{{ $group->id }}][]" value="{{ $option->id }}" data-fee="{{ $option->price }}" data-label="{{ $option->printLabel() }}" @checked(in_array($option->id, $chosenIds, true))><span class="justify-between"><b class="min-w-0 text-left font-semibold wrap-anywhere">{{ $option->name }}</b>@if($option->price > 0)<small class="money shrink-0 text-sm">+@vnd($option->price)</small>@endif</span></label>
                                @endforeach
                            </div>
                        @else
                            <div class="{{ $pairs ? 'grid grid-cols-2 gap-2 sm:grid-cols-4' : 'flex flex-wrap gap-2' }}">
                                @if(! $group->is_required)
                                    <label class="opt grow {{ $paid ? 'basis-20' : '' }}"><input type="radio" name="options[{{ $group->id }}]" value="" @checked($options->whereIn('id', $chosenIds)->isEmpty())><span>Không chọn</span></label>
                                @endif
                                @foreach($options as $option)
                                    <label class="opt grow {{ $paid ? 'basis-20' : '' }}">
                                        <input type="radio" name="options[{{ $group->id }}]" value="{{ $option->id }}" data-fee="{{ $option->price }}" data-label="{{ $option->printLabel() }}" @checked(in_array($option->id, $chosenIds, true)) @required($group->is_required)>
                                        @if($paid)
                                            <span class="flex-col gap-0 px-1 py-3"><b class="max-w-full text-center font-semibold wrap-anywhere">{{ $option->name }}</b><small class="text-sm">@if($option->price > 0)+@vnd($option->price)@else Giá gốc @endif</small></span>
                                        @else
                                            <span class="text-center wrap-anywhere">{{ $option->name }}</span>
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </fieldset>
                @endforeach

                <div class="grid grid-cols-1 items-end gap-5 sm:grid-cols-[minmax(0,1fr)_auto] lg:block">
                    <x-tem :live="$groups->isNotEmpty()" class="lg:hidden" :name="$product->name" :line="$line" :tone="$tone" :corner="'× '.$quantity" :price="$unit * $quantity" :price-prefix="$from" />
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
                    <button class="btn btn-go w-full py-3 text-lg" @disabled($blocked)>{{ $action }}, <span class="money" id="sticky-price" data-total>{{ $from }}@vnd($unit * $quantity)</span></button>
                </div>
            </div>
        </div>
    </div>
    {{-- Luôn là trường cuối cùng: form dài quá giới hạn của PHP bị cắt từ đuôi, thiếu trường này thì server biết để từ chối. --}}
    <input type="hidden" name="form_end" value="1">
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
