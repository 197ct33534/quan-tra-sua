@extends('layouts.app')

@section('title', $activeCategory ? $activeCategory->name : 'Thực đơn')

@section('content')
<div class="mx-auto max-w-7xl px-4 pb-6 pt-8 lg:px-8 lg:pt-12">
    <h1 class="text-4xl lg:text-6xl">{{ $activeCategory ? $activeCategory->name : 'Thực đơn' }}</h1>
</div>
<div class="sticky top-16 z-30 border-y-[1.5px] border-ink bg-paper">
    <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-2 md:flex-row md:items-center lg:px-8">
        <nav class="-mx-4 flex gap-1 overflow-x-auto px-4 md:mx-0 md:px-0" aria-label="Danh mục">
            <a href="{{ route('menu', array_filter($keep = request()->only('q', 'sort', 'min_price', 'max_price'))) }}" @if(! $activeCategory) aria-current="page" @endif class="flex h-11 shrink-0 items-center rounded-lg px-3.5 font-semibold {{ $activeCategory ? 'hover:bg-mist' : 'bg-ink text-white' }}">Tất cả</a>
            @foreach($categories as $category)
                @php($on = $activeCategory?->is($category))
                <a href="{{ route('menu', array_filter(['category' => $category->slug] + $keep)) }}" @if($on) aria-current="page" @endif class="flex h-11 shrink-0 items-center rounded-lg px-3.5 font-semibold {{ $on ? 'bg-ink text-white' : 'hover:bg-mist' }}">{{ $category->name }}</a>
            @endforeach
        </nav>
        <form action="{{ route('menu') }}" method="GET" role="search" class="flex gap-2 md:ml-auto">
            @if($activeCategory)<input type="hidden" name="category" value="{{ $activeCategory->slug }}">@endif
            <label class="sr-only" for="q">Tìm món</label>
            <input type="search" name="q" id="q" value="{{ request('q') }}" placeholder="Tìm món" class="field md:w-60">
            <label class="sr-only" for="sort">Sắp xếp</label>
            <select name="sort" id="sort" class="field w-30 shrink-0 px-2 md:w-34 md:px-3" data-autosubmit>
                @foreach(['default' => 'Phổ biến', 'price_asc' => 'Giá tăng', 'price_desc' => 'Giá giảm', 'newest' => 'Mới nhất'] as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @foreach(['min_price', 'max_price'] as $key)
                @if(request()->filled($key))<input type="hidden" name="{{ $key }}" value="{{ request()->integer($key) }}">@endif
            @endforeach
            <button class="btn btn-line" aria-label="Tìm"><x-icon name="search" /></button>
        </form>
    </div>
</div>

@forelse($groups as $group)
    @php($category = $group->first()->category)
    <section class="tone-{{ $category->tone }} bg-tone border-b-[1.5px] border-ink">
        <div class="mx-auto max-w-7xl px-4 py-8 lg:px-8 lg:py-12">
            @if(! $activeCategory)<h2 class="text-3xl lg:text-4xl">{{ $category->name }}</h2>@endif
            <div class="-mx-3 mt-2 grid grid-cols-2 gap-y-4 md:grid-cols-3 lg:grid-cols-4">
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
