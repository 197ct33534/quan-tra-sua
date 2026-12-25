@props(['name', 'line' => null, 'top' => null, 'corner' => null, 'tone' => 'taro', 'price' => null, 'pricePrefix' => '', 'heading' => 'p', 'live' => false])
{{-- Tem dán ly: dùng chung ở trang món, giỏ hàng, đơn hàng và bàn điều hành. `live`: luôn có chỗ cho dòng lựa chọn để script điền vào. --}}
<div {{ $attributes->class(['tem', 'tone-'.$tone]) }}>
    <div class="tem-paper">
        <div class="tem-top"><span class="truncate">{{ $top ?? $settings->all()['name'] }}</span><span class="shrink-0" data-tem-corner>{{ $corner }}</span></div>
        <{{ $heading }} class="tem-name">{{ $name }}</{{ $heading }}>
        @if($live || filled($line))
            <p class="tem-line" data-tem-line>{{ $line }}</p>
        @endif
        {{ $slot }}
        @if($price !== null)
            <p class="money mt-2 text-xl font-bold" data-tem-price>{{ $pricePrefix }}@vnd($price)</p>
        @endif
    </div>
</div>
