{{-- Một tổng chia hai phần. Tham số: $title, $icon, $parts = [tên => số đơn], $total. --}}
<div class="split">
    <h3><x-icon :name="$icon" />{{ $title }}</h3>
    <div class="split-bar" aria-hidden="true">
        @foreach($parts as $label => $qty)
            {{-- Phần quá mỏng thì không đủ chỗ in số, số vẫn có ở dòng dưới. --}}
            @if($qty > 0)<i style="flex-grow: {{ $qty }}">@if($qty * 100 / $total >= 14){{ \App\Support\SalesChart::percent($qty, $total) }}@endif</i>@else<i hidden></i>@endif
        @endforeach
    </div>
    <dl>
        @foreach($parts as $label => $qty)
            <div><dt>{{ $label }}</dt><dd><b>{{ number_format($qty, 0, ',', '.') }}</b> đơn<span @class(['sr-only' => $qty * 100 / $total >= 14])>, {{ \App\Support\SalesChart::percent($qty, $total) }}</span></dd></div>
        @endforeach
    </dl>
</div>
