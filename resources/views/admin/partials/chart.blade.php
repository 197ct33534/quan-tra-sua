{{-- Biểu đồ cột vẽ sẵn ở máy chủ, số liệu từ App\Support\SalesChart. Tham số: $id, $title, $chart, $note (chuỗi, tùy chọn).
     Mỗi cột là một nút chọn ẩn: chạm vào, hoặc Tab rồi bấm phím mũi tên là thấy số tiền, không cần script. --}}
@php
    $short = \App\Support\SalesChart::short(...);
    $money = fn (int $value) => number_format($value, 0, ',', '.').'đ';
    $count = count($chart['points']);
    $top = $chart['top'];
    $at = fn (int $index) => round(($index + 0.5) * 100 / $count, 2).'%';
    $start = array_search(true, array_column($chart['points'], 'focus'), true);
    $height = fn (int $value) => round($value * 100 / $top, 2).'%';
@endphp
<figure class="chart">
    <figcaption>
        <h2>{{ $title }}</h2>
        @isset($note)<p>{{ $note }}</p>@endisset
        {{-- Màn hẹp không đủ chỗ ghi cạnh vạch trung bình thì ghi ở đây. --}}
        @if($chart['average'])<p class="chart-key" aria-hidden="true">Trung bình {{ $short($chart['average']) }} mỗi {{ $chart['weekly'] ? 'tuần' : 'ngày' }}</p>@endif
    </figcaption>
    <div @class(['chart-frame', 'has-average' => $chart['average'], 'is-few' => $count <= 10])>
        <div class="chart-scale" aria-hidden="true"><span>{{ $short($top) }}</span><span>{{ $short($top / 2) }}</span><span>0</span></div>
        <div class="chart-plot" role="radiogroup" aria-label="{{ $title }}. Dùng phím mũi tên để xem từng cột.">
            <div class="chart-columns">
                @foreach($chart['points'] as $point)
                    <label @class(['chart-column', 'is-focus' => $point['focus']]) style="--at: {{ $at($loop->index) }}; --value: {{ $height($point['value']) }}">
                        <input type="radio" name="{{ $id }}" aria-label="{{ $point['name'] }}: {{ $money($point['value']) }}" autocomplete="off" @checked($loop->index === $start)>
                        <i></i>
                        <span class="chart-tip" aria-hidden="true"><b>{{ $money($point['value']) }}</b>{{ $point['name'] }}</span>
                    </label>
                @endforeach
            </div>
            @if($chart['average'])
                <div class="chart-average" style="--value: {{ $height($chart['average']) }}" aria-hidden="true"><span>TB<b>{{ $short($chart['average']) }}</b></span></div>
            @endif
            <div class="chart-caps" aria-hidden="true">
                @foreach($chart['points'] as $point)
                    @if($point['cap'])
                        <b style="--at: {{ $at($loop->index) }}; --value: {{ $height($point['value']) }}">{{ $short($point['value']) }}</b>
                    @endif
                @endforeach
            </div>
            <div @class(['chart-ticks', 'has-sub' => end($chart['points'])['sub']]) aria-hidden="true">
                @foreach($chart['points'] as $point)
                    @if($point['label'])
                        <span @class(['is-now' => $point['now'], 'is-wide' => $point['label'] === 'wide']) style="--at: {{ $at($loop->index) }}">@if($point['tick'] === 'Hôm nay')<span class="tick-long">Hôm nay</span><span class="tick-short">Nay</span>@else{{ $point['tick'] }}@endif @if($point['sub'])<small>{{ $point['sub'] }}</small>@endif</span>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
    <details class="chart-table">
        <summary class="link">Xem bảng số</summary>
        <div class="chart-table-scroll"><table class="grid-table">
            <thead><tr><th scope="col">{{ $chart['unit'] }}</th><th scope="col" class="text-right">Doanh thu</th></tr></thead>
            <tbody>
                @foreach($chart['rows'] as [$name, $value])<tr><th scope="row">{{ $name }}</th><td class="money text-right">{{ $money($value) }}</td></tr>@endforeach
                @if($chart['average'])<tr><th scope="row">Trung bình mỗi ngày</th><td class="money text-right"><b>{{ $money($chart['per_day']) }}</b></td></tr>@endif
            </tbody>
        </table></div>
    </details>
</figure>
