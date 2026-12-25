@if($list)
    @include('admin.orders.list')
@else
    @if($refunds->isNotEmpty())
        <div class="notice notice-bad mb-4 flex-wrap"><x-icon name="alert" /><span>Đơn đã hủy nhưng khách đã trả tiền, cần hoàn lại:</span>
            @foreach($refunds as $order)<a href="{{ route('admin.orders.show', $order) }}" class="link">{{ $order->order_code }}, <span class="money">@vnd($order->total)</span></a>@endforeach</div>
    @endif
    <p class="mb-4"><b>{{ $orders->sum(fn($group) => $group->count()) }}</b> đơn đang xử lý · Hôm nay đã xong <b>{{ $deskCounts['completed_today'] }}</b> đơn.</p>
    <div class="order-columns grid items-start gap-4">
        @foreach($columns as $status => $label)
            <section data-column="{{ $status }}" aria-label="{{ $label }}">
                <h2 class="flex items-center justify-between rounded-lg bg-paper px-3 py-2 text-lg tracking-normal">{{ $label }} <span class="money rounded px-2 {{ $status === 'pending' && $deskCounts[$status] ? 'bg-sate text-white' : 'bg-mist' }}">{{ $deskCounts[$status] }}</span></h2>
                <div class="mt-3 space-y-4 px-px">
                    @forelse($orders->get($status, []) as $order)
                        <x-tem data-order="{{ $order->order_code }} {{ $order->customer_name }} {{ $order->phone }}" data-method-value="{{ $order->fulfillment }}" :tone="$order->fulfillment === 'takeaway' ? 'yolk' : 'taro'" :top="$order->order_code" :name="$order->customer_name" heading="h3">
                            <p class="flex flex-wrap items-center gap-x-3 text-sm font-medium"><span class="inline-flex items-center gap-1.5"><x-icon :name="$order->fulfillment === 'takeaway' ? 'store' : 'truck'" class="size-4 shrink-0" />{{ $order->fulfillment === 'takeaway' ? 'Nhận tại quán' : 'Giao hàng' }}</span><a class="link" href="tel:{{ $order->phone }}">{{ $order->phone }}</a><time data-since="{{ $order->created_at->timestamp }}" datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->format('H:i d/m') }}</time></p>
                            <ul class="mt-2 space-y-1.5 border-t border-line pt-2">
                                @foreach($order->items as $item)
                                    <li><b>{{ $item->quantity }} × {{ $item->product_name }}</b>@if(filled($line = \App\Models\OrderItem::variantLine($item)))<span class="block text-sm">{{ $line }}</span>@endif @if($item->note)<p class="mt-1 rounded bg-yolk px-2 py-1 text-sm font-medium">{{ $item->note }}</p>@endif</li>
                                @endforeach
                            </ul>
                            @if($order->note)<p class="mt-2 rounded bg-yolk px-2 py-1 text-sm font-medium">{{ $order->note }}</p>@endif
                            <p class="mt-2 flex items-baseline justify-between gap-2 border-t border-line pt-2"><span class="text-sm">{{ $order->payment_method === 'cod' ? 'Tiền mặt' : 'VietQR' }}. {{ $order->payment_label }}</span><b class="money text-lg">@vnd($order->total)</b></p>
                            <div class="mt-3 space-y-2">
                                @include('admin.orders.advance')
                                <p class="flex flex-wrap gap-x-4">
                                    <a class="link inline-flex min-h-11 items-center text-sm" href="{{ route('admin.orders.show', $order) }}" aria-label="Chi tiết đơn {{ $order->order_code }}">Chi tiết</a>
                                    <a class="link inline-flex min-h-11 items-center text-sm" href="{{ route('admin.orders.labels', $order) }}" target="_blank" aria-label="In tem đơn {{ $order->order_code }}">In tem</a>
                                    <a class="link inline-flex min-h-11 items-center text-sm" href="{{ route('admin.orders.print', $order) }}" target="_blank" aria-label="In bill đơn {{ $order->order_code }}">In bill</a>
                                </p>
                            </div>
                        </x-tem>
                    @empty
                        <p class="rounded-lg border-[1.5px] border-dashed border-[#9b8d98] px-3 py-6 text-center text-ink-soft">Chưa có đơn</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
@endif
