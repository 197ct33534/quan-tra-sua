{{-- Nhãn tăng giảm: $now, $before. $past là cách gọi mốc so sánh, dùng khi mốc đó chưa có doanh thu. --}}
@php
    $change = \App\Services\SalesReport::change($now, $before);
    [$tone, $sign, $text] = match (true) {
        $change === null => ['is-same', null, $past.($now === 0 ? ' cũng chưa có doanh thu' : ' chưa có doanh thu')],
        $change === 0 => ['is-same', 'minus', 'Tương đương'],
        $change > 0 => ['is-up', 'up', 'Tăng '.number_format($change, 0, ',', '.').'%'],
        default => ['is-down', 'down', 'Giảm '.abs($change).'%'],
    };
@endphp
<span class="delta {{ $tone }}">@if($sign)<x-icon :name="$sign" class="size-4 shrink-0" />@endif{{ $text }}</span>
