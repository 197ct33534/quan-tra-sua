@extends('layouts.app')

@section('title', 'Chọn giao diện')
@push('head')<meta name="robots" content="noindex">@endpush

@section('content')
<div class="mx-auto max-w-7xl px-4 py-10 lg:px-8 lg:py-14">
    <h1 class="text-4xl lg:text-6xl">Chọn giao diện</h1>
    <p class="mt-4 max-w-2xl text-lg">Chọn một trong {{ count($themes) }} giao diện để xem thử trên trình duyệt này. @if(auth()->user()?->isAdmin()) Bấm “Áp dụng giao diện” để đổi cho tất cả khách hàng. @endif</p>
    <ul class="mt-10 grid gap-x-8 gap-y-14 md:grid-cols-2">
        @foreach($themes as $key => $theme)
            <li>
                <a href="{{ route('themes.preview', $key) }}" class="group block">
                    <span class="relative block pb-8 pr-10">
                        <img src="{{ asset("images/themes/preview/$key.webp") }}" alt="Trang chủ giao diện {{ $theme['name'] }} trên máy tính" width="960" height="640" loading="lazy" class="w-full rounded-lg border border-line shadow-lg transition-transform duration-300 group-hover:-translate-y-1">
                        <img src="{{ asset("images/themes/preview/$key-mobile.webp") }}" alt="" width="260" height="520" loading="lazy" class="absolute bottom-0 right-0 w-[21%] rounded-lg border border-line shadow-xl">
                    </span>
                    <span class="mt-4 flex items-center justify-between gap-4"><h2 class="text-2xl lg:text-3xl">{{ $theme['name'] }}</h2><span class="flex gap-1.5" aria-hidden="true">@foreach($theme['swatches'] as $color)<i class="size-6 rounded-full border border-line" style="background: {{ $color }}"></i>@endforeach</span></span>
                </a>
                <p class="mt-2">{{ $theme['summary'] }}</p>
                <p class="mt-1 text-ink-soft">Hợp với: {{ $theme['fits'] }}</p>
                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <a href="{{ route('themes.preview', $key) }}" class="btn btn-line">Xem thử</a>
                    @if($settings->all()['theme'] === $key)
                        <strong>Quán đang dùng</strong>
                    @elseif(auth()->user()?->isAdmin())
                        @include('themes.apply', ['themeKey' => $key])
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    <p class="mt-14 border-t border-line pt-5 text-sm text-ink-soft">Các giao diện được thiết kế riêng, có tham khảo phong cách chung của những chuỗi đồ uống lớn ({{ collect($themes)->pluck('inspired')->filter()->join(', ') }}). Không dùng logo, hình ảnh hay nội dung của họ và không liên kết với họ.</p>
</div>
@endsection
