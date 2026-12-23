@php
    $tone = ['pending' => 'bg-yolk', 'confirmed' => 'bg-taro', 'preparing' => 'bg-ember', 'delivering' => 'bg-taro', 'completed' => 'bg-matcha', 'cancelled' => 'bg-[#ffe1d9]'][$order->status];
@endphp
<span class="inline-block whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold {{ $tone }}">{{ $order->status_label }}</span>
