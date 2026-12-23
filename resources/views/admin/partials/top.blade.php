<h2 class="font-display text-lg font-bold tracking-normal">Món bán chạy, theo số phần</h2>
@php($peak = max(1, (int) $top->max('qty')))
<ol class="mt-4 space-y-3">
    @forelse($top->take($limit ?? 10) as $item)
        <li><div class="flex justify-between gap-3"><span>{{ $item->product_name }}</span><b class="money">{{ $item->qty }}</b></div>
            <div class="mt-1 h-2 rounded-r bg-taro-ink" style="width: {{ round($item->qty * 100 / $peak, 1) }}%"></div></li>
    @empty
        <li>Chưa có món bán ra trong khoảng này.</li>
    @endforelse
</ol>
