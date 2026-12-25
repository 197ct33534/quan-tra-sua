@props(['url' => null, 'alt' => ''])
{{-- Ảnh món trong đơn cũ. Món đã bị xóa khỏi thực đơn thì không còn ảnh, thay bằng dấu của quán cho nhẹ. --}}
@if($url)
    <img src="{{ $url }}" {{ $attributes->merge(['alt' => $alt, 'width' => 480, 'height' => 480]) }}>
@else
    <span class="order-gone" @if($alt !== '') role="img" aria-label="{{ $alt }}" @endif><x-icon name="dots" class="size-1/2 fill-current" /></span>
@endif
