{{-- Không đặt ô `form_end` ở đây: admin.js nhận form nhóm và form món bằng ô đó. --}}
<section class="panel mb-4 space-y-3 p-5" aria-label="Món vừa tạo từ mẫu">
    <p><b>{{ $pending['products']->count() }} món vừa tạo từ mẫu {{ $pending['template'] }} đang tắt bán:</b> {{ \App\Support\Text::names($pending['products']->map(fn ($row) => $row['product']->name.' '.$row['product']->priceLabel('từ '))) }}.</p>
    @foreach(\App\Services\PendingProducts::reasons($pending['products']) as $reason)
        <p class="font-semibold text-sate-ink">{{ $reason }}</p>
    @endforeach
    <form action="{{ route('admin.menu-templates.open') }}" method="POST" class="flex flex-wrap items-center gap-x-4 gap-y-2" data-lock>
        @csrf
        <input type="hidden" name="version" value="{{ $pending['version'] }}">
        @if($pending['ready'])
            <p class="grow">Bạn xem lại giá và ảnh trước nhé.</p>
            <button class="btn btn-go">Bật bán {{ $pending['ready'] }} món</button>
        @endif
        <button name="dismiss" value="1" class="btn btn-line">Để sau</button>
    </form>
</section>
