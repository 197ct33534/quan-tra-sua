@extends('layouts.app')

@section('title', 'Đơn của tôi')

@php
    use App\Models\Order;
    use App\Models\OrderItem;

    $steps = [...Order::OPEN_STATUSES, 'completed'];
    $icon = fn (Order $order) => match ($order->status) {
        'pending' => 'clock',
        'preparing' => 'cup',
        'delivering' => $order->fulfillment === 'takeaway' ? 'store' : 'truck',
        'cancelled' => 'x',
        default => 'check',
    };
    $tone = fn (OrderItem $item) => 'tone-'.($item->product?->category?->tone ?? 'taro');
    $photo = fn (OrderItem $item) => $photos[$item->product_id ?? 0] ?? null;
@endphp

@section('content')
<div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
    <h1 class="text-4xl lg:text-5xl">Đơn của tôi</h1>

    @if($open->isNotEmpty())
        <section class="mt-6" aria-labelledby="don-dang-lam">
            <h2 id="don-dang-lam" class="sr-only">Đơn đang xử lý</h2>
            <ul class="space-y-4">
                @foreach($open as $order)
                    @php($at = array_search($order->status, $steps, true))
                    <li class="order-now rounded-xl border-(length:--stroke) border-edge bg-paper">
                        <div class="order-now-head">
                            <span class="order-now-icon"><x-icon :name="$icon($order)" class="size-6" /></span>
                            <div class="min-w-0">
                                <h3 class="text-2xl">{{ $order->headline() }}</h3>
                                <p class="text-sm text-ink-soft">Bước {{ $at + 1 }}/{{ count($steps) }}, {{ mb_strtolower($order->status_label) }}</p>
                            </div>
                        </div>
                        <ol class="order-steps">
                            @foreach($steps as $i => $step)
                                <li @class(['is-done' => $i <= $at]) @if($i === $at) aria-current="step" @endif><span>{{ $order->labelFor($step) }}</span></li>
                            @endforeach
                        </ol>
                        <div class="order-now-foot">
                            <div class="hidden shrink-0 gap-1.5 sm:flex">
                                @foreach($order->items->take(3) as $item)
                                    <span class="order-thumb {{ $tone($item) }}"><x-order-photo :url="$photo($item)" :alt="$item->product_name" /></span>
                                @endforeach
                            </div>
                            <div class="min-w-0 grow">
                                <p class="font-semibold">{{ $order->items->sum('quantity') }} phần, <span class="money">@vnd($order->total)</span></p>
                                <p class="text-sm text-ink-soft">{{ Str::after($order->placedLabel(), 'Hôm nay, ') }}, {{ mb_strtolower($order->payment_label) }}</p>
                            </div>
                            <a href="{{ route('orders.show', $order->order_code) }}" class="btn btn-ink" aria-label="Xem đơn {{ $order->order_code }}">Xem đơn</a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if($last)
        @php($items = $last->items->sortBy(fn (OrderItem $item) => $item->unavailableNote() !== null)->take(3))
        <section class="order-again mt-6 rounded-xl border-(length:--stroke) border-edge bg-taro" aria-labelledby="dat-lai">
            <div class="order-again-head">
                <h2 id="dat-lai" class="text-3xl lg:text-4xl">Gọi lại như lần trước</h2>
                <p class="flex items-center gap-4">Đơn {{ mb_strtolower($last->placedLabel()) }}
                    <a href="{{ route('orders.show', $last->order_code) }}" class="link inline-flex min-h-11 items-center" aria-label="Xem đơn {{ $last->order_code }}">Xem đơn</a></p>
            </div>
            <ul class="order-again-items" data-count="{{ $items->count() }}">
                @foreach($items as $item)
                    <li>
                        <div class="order-again-photo">
                            <x-order-photo :url="$photo($item)" />
                            <span class="order-qty money">×{{ $item->quantity }}</span>
                        </div>
                        <div class="min-w-0">
                            <h3 class="order-again-name">{{ $item->product_name }}</h3>
                            @if(filled($line = OrderItem::customerLine($item)))<p class="order-again-line">@foreach(explode(' | ', $line) as $choice)<span>{{ $choice }}</span> @endforeach</p>@endif
                            @if($note = $item->unavailableNote())<p class="order-off mt-1.5">{{ $note }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="order-again-side">
                @if($last->items->count() > 3)<p class="font-semibold">và {{ $last->items->count() - 3 }} món khác</p>@endif
                <dl class="flex flex-wrap items-baseline justify-between gap-x-4 lg:block">
                    <dt>Tổng lần trước</dt>
                    <dd class="money text-2xl font-bold lg:text-4xl">@vnd($last->total)</dd>
                </dl>
                @include('partials.reorder', ['order' => $last, 'look' => 'btn-go order-again-btn'])
                <p class="text-sm">Món vào giỏ theo giá hiện tại, bạn xem lại rồi mới đặt.</p>
            </div>
        </section>
    @endif

    @if($orders->isNotEmpty())
        <section class="mt-10 lg:mt-14" aria-labelledby="don-truoc">
            <h2 id="don-truoc" class="text-2xl lg:text-3xl">Đơn trước đây</h2>
            <p class="mt-1 text-ink-soft">Giá món có thể đã đổi. Đặt lại sẽ tính theo giá hiện tại.</p>
            <ul class="mt-5 grid gap-4 md:grid-cols-2 lg:gap-5 xl:grid-cols-3">
                @foreach($orders as $order)
                    @php($more = $order->items->count() - 3)
                    <li @class(['order-card rounded-xl border-(length:--stroke) border-edge bg-paper', 'is-cancelled' => $order->status === 'cancelled'])>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="order-card-date">{{ $order->placedLabel() }}</h3>
                                <p class="text-xs text-ink-soft">{{ $order->order_code }}</p>
                            </div>
                            <p class="order-chip"><x-icon :name="$icon($order)" class="size-4 shrink-0" />{{ $order->status_label }}</p>
                        </div>
                        <ul class="order-lines" data-count="{{ $order->items->count() }}">
                            @foreach($order->items->take(3) as $item)
                                <li>
                                    <span class="order-thumb {{ $tone($item) }}"><x-order-photo :url="$photo($item)" loading="lazy" /></span>
                                    <div class="min-w-0">
                                        <p class="order-line-name">{{ $item->product_name }}</p>
                                        @if($note = $item->unavailableNote())
                                            <p class="order-off">{{ $note }}</p>
                                        @elseif(filled($line = OrderItem::customerLine($item)))
                                            <p class="order-line-choice">{{ $line }}</p>
                                        @endif
                                    </div>
                                    <span class="money font-semibold">×{{ $item->quantity }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if($more > 0)<p class="text-sm text-ink-soft">và {{ $more }} món khác</p>@endif
                        <div class="order-card-foot">
                            {{-- Chỉ nói chuyện thanh toán khi khác lẽ thường: xong mà chưa trả, hủy mà đã trả. --}}
                            @php($odd = (bool) $order->paid_at === ($order->status === 'cancelled'))
                            <p><span class="block text-xs text-ink-soft">{{ $odd ? $order->payment_label : 'Tổng đơn' }}</span>
                                <span class="money text-xl font-bold">@vnd($order->total)</span></p>
                            <div class="ml-auto flex items-center gap-4">
                                <a href="{{ route('orders.show', $order->order_code) }}" class="link inline-flex min-h-11 items-center" aria-label="Xem đơn {{ $order->order_code }}">Xem đơn</a>
                                @include('partials.reorder')
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8">{{ $orders->links() }}</div>
        </section>
    @elseif(! $orders->onFirstPage())
        <div class="mt-8 rounded-xl bg-taro px-6 py-12 text-center">
            <p class="text-xl font-semibold">Trang này không có đơn nào.</p>
            <a href="{{ route('orders.index') }}" class="btn btn-go mt-5">Về trang đầu</a>
        </div>
    @elseif($open->isEmpty() && ! $last)
        <div class="order-none mt-6 rounded-xl border-(length:--stroke) border-edge bg-taro">
            <div>
                <h2 class="text-3xl lg:text-4xl">Bạn chưa đặt đơn nào</h2>
                <p class="mt-3 text-lg">Đơn đầu tiên sẽ nằm ở đây. Lần sau muốn gọi lại, bạn chỉ cần bấm Đặt&nbsp;lại.</p>
                <a href="{{ route('menu') }}" class="btn btn-go mt-6 px-8 py-3 text-lg">Chọn món</a>
            </div>
            @if($suggested->isNotEmpty())
                <ul>
                    @foreach($suggested as $product)
                        <li><a href="{{ route('products.show', $product->slug) }}">
                            <img src="{{ $product->image_url }}" alt="" width="480" height="480" class="pour">
                            <span class="font-semibold">{{ $product->name }}</span></a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</div>
@endsection
