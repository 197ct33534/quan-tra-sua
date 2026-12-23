@extends('layouts.admin')

@section('title', 'Danh mục')
@section('heading', 'Danh mục')

@section('actions')
    <a href="{{ route('admin.categories.create') }}" class="btn btn-ink"><x-icon name="plus" />Thêm danh mục</a>
@endsection

@section('content')
<ul class="grid gap-4 md:grid-cols-2">
    @forelse($categories as $category)
        <li class="tone-{{ $category->tone }} bg-tone rounded-xl p-5 {{ $category->is_active ? '' : 'opacity-70' }}">
            <h2 class="text-2xl">{{ $category->name }}</h2>
            <p class="mt-1">{{ $category->description ?: 'Chưa có mô tả' }}</p>
            <p class="mt-3 font-medium">{{ $category->products_count }} món, thứ tự {{ $category->sort_order }}{{ $category->is_active ? '' : ', đang ẩn' }}</p>
            <div class="mt-2 flex gap-4"><a href="{{ route('admin.categories.edit', $category) }}" class="link py-2" aria-label="Sửa {{ $category->name }}">Sửa</a>
                <form action="{{ route('admin.categories.destroy', $category) }}" method="POST" data-confirm="Xóa danh mục {{ $category->name }}?">@csrf @method('DELETE')<button class="link py-2" aria-label="Xóa {{ $category->name }}">Xóa</button></form></div>
        </li>
    @empty
        <li class="panel p-8 text-center md:col-span-2">Chưa có danh mục nào.</li>
    @endforelse
</ul>
@endsection
