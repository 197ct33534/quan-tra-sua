@extends('layouts.app')

@section('title', $activeCategory ? $activeCategory->name : 'Thực đơn')

@section('content')
<div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-5 md:flex-row md:items-end md:justify-between lg:px-8 lg:pb-6 lg:pt-7">
    <h1 class="text-3xl sm:text-4xl lg:text-4xl">{{ $activeCategory ? $activeCategory->name : 'Thực đơn' }}</h1>
    <form action="{{ route('menu') }}" method="GET" role="search" class="flex shrink-0 gap-2">
        @if($activeCategory)<input type="hidden" name="category" value="{{ $activeCategory->slug }}">@endif
        <label class="sr-only" for="q">Tìm món</label>
        <input type="search" name="q" id="q" value="{{ request('q') }}" placeholder="Tìm món…" class="field px-2 sm:px-3 md:w-60">
        <label class="sr-only" for="sort">Sắp xếp</label>
        <select name="sort" id="sort" class="field w-28 shrink-0 px-1 sm:w-34 sm:px-3" data-autosubmit>
            @foreach(['default' => 'Phổ biến', 'price_asc' => 'Giá tăng', 'price_desc' => 'Giá giảm', 'newest' => 'Mới nhất'] as $value => $label)
                <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @foreach(['min_price', 'max_price'] as $key)
            @if(request()->filled($key))<input type="hidden" name="{{ $key }}" value="{{ request()->integer($key) }}">@endif
        @endforeach
        <button class="btn btn-line w-11 shrink-0 px-0" aria-label="Tìm"><x-icon name="search" /></button>
    </form>
</div>
<div class="category-bar sticky top-16 z-30 border-y-(length:--stroke) border-edge bg-paper">
    <div class="mx-auto max-w-7xl px-4 py-2 lg:px-8">
        <nav class="-mx-4 flex gap-1 overflow-x-auto px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0" aria-label="Danh mục" data-tabs>
            <a href="{{ route('menu', array_filter($keep = request()->only('q', 'sort', 'min_price', 'max_price'))) }}" @if(! $activeCategory) aria-current="page" @endif class="flex h-11 shrink-0 items-center rounded-lg px-3.5 font-semibold {{ $activeCategory ? 'hover:bg-mist' : 'bg-ink text-paper' }}">Tất cả</a>
            @foreach($categories as $category)
                @php($on = $activeCategory?->is($category))
                <a href="{{ route('menu', array_filter(['category' => $category->slug] + $keep)) }}" @if($on) aria-current="page" @endif class="flex h-11 shrink-0 items-center rounded-lg px-3.5 font-semibold {{ $on ? 'bg-ink text-paper' : 'hover:bg-mist' }}">{{ $category->name }}</a>
            @endforeach
        </nav>
    </div>
</div>

@if(request()->filled('q') && $groups->isNotEmpty())
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-3 px-4 py-2 lg:px-8">
        <span>{{ $groups->sum(fn($group) => $group->count()) }} món khớp với “{{ request('q') }}”</span>
        <a class="link shrink-0 py-3" href="{{ request()->fullUrlWithoutQuery('q') }}">Xóa tìm kiếm</a>
    </div>
@endif
@forelse($groups as $group)
    @php($category = $group->first()->category)
    <section class="band tone-{{ $category->tone }} bg-tone border-b-(length:--stroke) border-edge">
        <div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
            @if(! $activeCategory)<h2 class="text-3xl lg:text-4xl">{{ $category->name }}</h2>@endif
            <div class="menu-grid mt-2">
                @foreach($group as $product)
                    @include('partials.product-card', ['tone' => $category->tone, 'badge' => in_array($product->id, $bestIds) ? 'Bán chạy' : null])
                @endforeach
            </div>
        </div>
    </section>
@empty
    <div class="mx-auto max-w-7xl px-4 py-20 text-center">
        <p class="text-xl font-semibold">Không có món nào khớp{{ request('q') ? ' với “'.request('q').'”' : '' }}.</p>
        <a href="{{ route('menu') }}" class="btn btn-line mt-5">Xem cả thực đơn</a>
    </div>
@endforelse
@endsection
