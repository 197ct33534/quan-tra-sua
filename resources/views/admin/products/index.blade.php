@extends('layouts.admin')

@section('title', 'Món')
@section('heading', 'Món')

@section('actions')
    @if(auth()->user()->isAdmin())<a href="{{ route('admin.products.create') }}" class="btn btn-ink"><x-icon name="plus" />Thêm món</a>@endif
@endsection

@section('content')
<form action="{{ route('admin.products.index') }}" method="GET" role="search" class="mb-4 flex max-w-md gap-2">
    <input type="search" name="q" aria-label="Tìm món" placeholder="Tìm món" value="{{ request('q') }}" class="field"><button class="btn btn-line">Tìm</button>
</form>
<div class="panel overflow-hidden">
    <table class="grid-table">
        <thead><tr><th scope="col">Món</th><th scope="col" class="hidden md:table-cell">Danh mục</th><th scope="col" class="hidden text-right sm:table-cell">Giá</th><th scope="col">Còn bán</th>@if(auth()->user()->isAdmin())<th scope="col"><span class="sr-only">Thao tác</span></th>@endif</tr></thead>
        <tbody>
            @forelse($products as $product)
                <tr>
                    <td><div class="flex items-center gap-3"><img src="{{ $product->image_url }}" alt="" width="56" height="56" loading="lazy" class="hidden size-14 rounded-lg object-cover min-[420px]:block">
                        <div><p class="font-semibold">{{ $product->name }}</p>@if($product->is_featured)<span class="rounded bg-yolk px-1.5 text-sm font-medium">Nổi bật</span>@endif<p class="money sm:hidden">@vnd($product->price)</p></div></div></td>
                    <td class="hidden md:table-cell">{{ $product->category->name ?? '—' }}</td>
                    <td class="money hidden text-right sm:table-cell"><b>@vnd($product->price)</b>
                        @if($product->has_options)<p class="text-sm text-ink-soft">@forelse($product->sizes as $size){{ $size->code }} +@vnd($size->price){{ $loop->last ? '' : ', ' }}@empty<span class="font-semibold text-sate-ink">Chưa có size, khách chưa mua được</span>@endforelse</p>@endif</td>
                    <td>@include('admin.partials.switch', ['name' => 'Còn bán '.$product->name, 'url' => route('admin.products.availability', $product), 'field' => 'available', 'on' => 'Còn', 'off' => 'Hết', 'checked' => $product->is_available])</td>
                    @if(auth()->user()->isAdmin())
                        <td><div class="flex flex-wrap justify-end gap-x-4"><a href="{{ route('admin.products.edit', $product) }}" class="link py-2" aria-label="Sửa {{ $product->name }}">Sửa</a>
                            <form action="{{ route('admin.products.destroy', $product) }}" method="POST" data-confirm="Xóa món {{ $product->name }}?">@csrf @method('DELETE')<button class="link py-2" aria-label="Xóa {{ $product->name }}">Xóa</button></form></div></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="py-10 text-center">Không có món nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $products->links() }}</div>
@endsection
