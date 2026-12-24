@php
    // Trục tròn số: 1, 2, 2.5 hoặc 5 nhân lũy thừa của 10.
    $max = max(1, max($data));
    $power = 10 ** floor(log10($max));
    $top = $power * collect([1, 2, 2.5, 5, 10])->first(fn ($step) => $step * $power >= $max);
    $short = fn ($value) => $value >= 1000000 ? rtrim(rtrim(number_format($value / 1000000, 2, ',', '.'), '0'), ',').' tr' : number_format($value / 1000, 0, ',', '.').'k';
    $every = max(1, (int) ceil(count($data) / 8));
    $keys = array_keys($data);
    $peakKey = max($data) > 0 ? array_search(max($data), $data, true) : null;
@endphp
<figure>
    <figcaption class="font-display text-lg font-bold">{{ $title }}</figcaption>
    @if($peakKey === null)
        <p class="my-5 rounded-lg bg-mist px-4 py-6 text-center text-sm text-ink-soft">Chưa ghi nhận doanh thu trong khoảng này.</p>
    @else
    <div class="mt-8 flex gap-2" aria-hidden="true">
        <div class="money flex h-48 flex-col justify-between text-right text-[13px] leading-none text-ink-soft"><span>{{ $short($top) }}</span><span>{{ $short($top / 2) }}</span><span>0</span></div>
        <div class="@container min-w-0 grow">
            <div class="relative h-48">
                <div class="absolute inset-x-0 top-0 border-t border-line"></div><div class="absolute inset-x-0 top-1/2 border-t border-line"></div>
                <div class="absolute inset-0 flex gap-[2px] border-b-[1.5px] border-ink">
                    @foreach($data as $key => $value)
                        <div class="bar" style="--point: {{ round(($loop->index + 0.5) * 100 / $loop->count, 2) }}%; --value: {{ round($value * 100 / $top, 2) }}%">
                            <i></i>
                            <span>{{ $label($key) }}: @vnd($value)</span>
                            @if($key === $peakKey)<b class="money absolute -translate-y-1 text-[13px] font-semibold">{{ $short($value) }}</b>@endif
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mt-1.5 flex gap-[2px] text-[13px] leading-none text-ink-soft">
                @foreach($keys as $i => $key)
                    <span class="relative h-4 min-w-0 flex-1">
                        @if($i % $every === 0)
                            <span @class([
                                'absolute left-1/2 -translate-x-1/2 whitespace-nowrap',
                                '@max-[23rem]:hidden' => $i % (2 * $every) !== 0,
                                '@max-[23rem]:left-auto @max-[23rem]:right-0 @max-[23rem]:translate-x-0' => $loop->last,
                            ])>{{ $label($key) }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        </div>
    </div>
    @endif
    <details class="mt-3">
        <summary class="link inline-flex min-h-11 items-center text-sm">Xem bảng số</summary>
        <div class="max-h-72 overflow-y-auto"><table class="grid-table">
            <thead><tr><th scope="col">{{ $unit }}</th><th scope="col" class="text-right">Doanh thu</th></tr></thead>
            <tbody>@foreach($data as $key => $value)<tr><th scope="row">{{ $label($key) }}</th><td class="money text-right">@vnd($value)</td></tr>@endforeach</tbody>
        </table></div>
    </details>
</figure>
