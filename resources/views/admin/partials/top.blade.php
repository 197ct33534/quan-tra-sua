{{-- Tham số: $top, $limit (tùy chọn), $title. --}}
@php($peak = max(1, (int) $top->max('qty')))
<h2 class="card-title">{{ $title ?? 'Món bán chạy' }}</h2>
<p class="card-note">Tính theo số phần đã bán</p>
<ol class="ranks">
    @foreach($top->take($limit ?? 10) as $item)
        <li @class(['rank', 'is-top' => $loop->iteration <= 3])>
            <span @class(['rank-photo', 'is-gone' => ! $item->product])>
                <img src="{{ $item->product?->image_url ?? asset('images/product-default.svg') }}" alt="" width="56" height="56" loading="lazy">
                <span class="rank-number"><span class="sr-only">Hạng </span>{{ $loop->iteration }}</span>
            </span>
            <span class="rank-name">{{ $item->product_name }}@unless($item->product)<small>Không còn trong thực đơn</small>@endunless</span>
            <b class="rank-value">{{ number_format($item->qty, 0, ',', '.') }}<small> phần</small></b>
            <span class="rank-bar" aria-hidden="true"><i style="width: {{ round($item->qty * 100 / $peak, 1) }}%"></i></span>
        </li>
    @endforeach
</ol>
