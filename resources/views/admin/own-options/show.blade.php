@extends('layouts.admin')

@section('title', "$group · $option")
@section('heading', "$group · $option")

@section('actions')
    <a href="{{ route('admin.option-groups.index') }}" class="btn btn-line"><x-icon name="back" />Lựa chọn món</a>
@endsection

@php($link = fn (?int $id) => route('admin.own-options.show', ['nhom' => $group, 'lua_chon' => $option, 'danh_muc' => $id]))
@section('content')
<noscript><style>[data-js] { display: none !important }</style></noscript>
<div class="max-w-4xl space-y-4">
    @if($categories->count() > 1 || $category)
        <nav class="flex flex-wrap gap-2" aria-label="Lọc theo danh mục">
            <a href="{{ $link(null) }}" class="btn {{ $category ? 'btn-line' : 'btn-ink' }}" @if(! $category) aria-current="page" @endif>Tất cả</a>
            @foreach($categories as $id => $rows)
                <a href="{{ $link($id) }}" class="btn {{ $category === $id ? 'btn-ink' : 'btn-line' }}" @if($category === $id) aria-current="page" @endif>{{ $rows[0]->category_name }} ({{ $rows->unique('product_id')->count() }})</a>
            @endforeach
        </nav>
    @endif
    @if($chosen->count() > 1)
        <p>Lựa chọn này có ở {{ $chosen->count() }} danh mục nên chưa chọn sẵn món nào. Cùng tên chưa chắc cùng nguyên liệu, như ly L và pizza L.</p>
    @endif
    @if($chosen->isEmpty())
        <p class="panel p-8 text-center">Danh mục này không còn món nào có lựa chọn {{ $option }}.</p>
    @else
        {{-- `form_end` phải là ô cuối cùng của form: thiếu nó nghĩa là máy chủ chưa nhận đủ. --}}
        <form action="{{ route('admin.own-options.update') }}" method="POST" autocomplete="off" data-switch-many data-lock>
            @csrf @method('PUT')
            <input type="hidden" name="group" value="{{ $group }}">
            <input type="hidden" name="option" value="{{ $option }}">
            @if($category)<input type="hidden" name="danh_muc" value="{{ $category }}">@endif
            <input type="hidden" name="version" value="{{ $version }}">
            <div class="space-y-4">
                @foreach($chosen as $rows)
                    <fieldset class="panel p-5" data-category>
                        <legend class="sr-only">{{ $rows[0]->category_name }}</legend>
                        <div class="flex flex-wrap items-center gap-x-4">
                            <h2 class="grow text-lg">{{ $rows[0]->category_name }}</h2>
                            <label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium" data-js><input type="checkbox" class="size-5 accent-ink" data-check-all aria-label="Chọn cả danh mục {{ $rows[0]->category_name }}">Chọn cả danh mục</label>
                        </div>
                        <div class="gap-x-10 sm:columns-2">
                            @foreach($rows as $row)
                                <label class="flex min-h-11 cursor-pointer break-inside-avoid items-center gap-3 border-b border-line py-1"><input type="checkbox" name="ids[]" value="{{ $row->id }}" data-product="{{ $row->product_id }}" class="size-5 shrink-0 accent-ink" @checked($chosen->count() === 1)><span class="min-w-0 grow">{{ $row->product_name }}</span><span class="shrink-0 rounded px-1.5 text-sm font-medium {{ $row->is_available ? 'bg-matcha' : 'bg-line' }}">{{ $row->is_available ? 'Đang còn' : 'Đang hết' }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
            <div class="save-actions mt-5 flex gap-2">
                <button name="available" value="0" class="btn btn-ink flex-1" data-verb="Tắt">Tắt ở các món đã chọn</button>
                <button name="available" value="1" class="btn btn-line flex-1" data-verb="Bật">Bật ở các món đã chọn</button>
            </div>
            <input type="hidden" name="form_end" value="1">
        </form>
    @endif
</div>
@endsection
