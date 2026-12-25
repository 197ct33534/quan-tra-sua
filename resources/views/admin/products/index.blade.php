@extends('layouts.admin')

@section('title', 'Món')
@section('heading', 'Món')

@section('actions')
    @if(auth()->user()->isAdmin())
        <a href="{{ route('admin.menu-templates.index') }}" class="btn btn-line">Dùng mẫu theo ngành</a>
        <a href="{{ route('admin.products.create') }}" class="btn btn-ink"><x-icon name="plus" />Thêm món</a>
    @endif
@endsection

@section('content')
@includeWhen($pending, 'admin.menu-templates._created')
<form action="{{ route('admin.products.index') }}" method="GET" role="search" class="mb-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-[1fr_15rem_11rem_auto]">
    <input type="search" name="q" aria-label="Tìm món" placeholder="Tìm món" value="{{ request('q') }}" class="field">
    <select name="category" class="field" aria-label="Danh mục">
        <option value="">Tất cả danh mục</option>
        @foreach($categories as $category)
            <option value="{{ $category->id }}" @selected(request()->integer('category') === $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    <select name="available" class="field" aria-label="Tình trạng bán">
        <option value="">Mọi tình trạng</option>
        <option value="1" @selected(request('available') === '1')>Còn bán</option>
        <option value="0" @selected(request('available') === '0')>Hết món</option>
    </select>
    <button class="btn btn-line shrink-0">Tìm</button>
</form>
<div class="mb-3 flex items-center gap-4 text-sm">
    <span>{{ $products->total() }} món</span>
    @if(request()->anyFilled(['q', 'category', 'available']))
        <a class="link" href="{{ route('admin.products.index') }}">Xóa bộ lọc</a>
    @endif
</div>
<div class="panel">
    <table class="grid-table catalog-table">
        <thead class="max-md:sr-only"><tr><th scope="col">Món</th><th scope="col">Danh mục</th><th scope="col" class="text-right">Giá</th><th scope="col">Còn bán</th>@if(auth()->user()->isAdmin())<th scope="col"><span class="sr-only">Thao tác</span></th>@endif</tr></thead>
        <tbody>
            @forelse($products as $product)
                <tr>
                    <td class="col-span-full"><div class="flex items-center gap-3"><img src="{{ $product->image_url }}" alt="" width="56" height="56" loading="lazy" class="size-12 shrink-0 rounded-lg object-cover md:size-14">
                        <div><p class="font-semibold">{{ $product->name }}</p>@if($product->is_featured)<span class="rounded bg-yolk px-1.5 text-sm font-medium">Nổi bật</span>@endif</div></div></td>
                    <td class="max-md:text-sm max-md:text-ink-soft">{{ $product->category->name ?? '—' }}</td>
                    <td class="text-right"><b class="money">@vnd($product->price)</b>
                        @if($blocked = $product->blockedGroup())<p class="text-sm font-semibold text-sate-ink">{{ $blocked->name }}: hết lựa chọn, khách chưa mua được</p>
                        @elseif($product->optionGroups->isNotEmpty())<p class="text-sm text-ink-soft">{{ $product->optionGroups->pluck('name')->join(', ') }}</p>@endif</td>
                    <td>@include('admin.partials.switch', ['name' => 'Còn bán '.$product->name, 'url' => route('admin.products.availability', $product), 'field' => 'available', 'on' => 'Còn', 'off' => 'Hết', 'checked' => $product->is_available])</td>
                    @if(auth()->user()->isAdmin())
                        <td class="col-span-full"><div class="flex flex-wrap justify-end gap-x-4"><a href="{{ route('admin.products.edit', $product) }}" class="link py-2" aria-label="Sửa {{ $product->name }}">Sửa</a>
                            <a href="{{ route('admin.products.create', ['giong' => $product->id]) }}" class="link py-2" aria-label="Thêm món giống {{ $product->name }}">Thêm món giống</a>
                            <form action="{{ route('admin.products.destroy', $product) }}" method="POST" data-confirm="Xóa món {{ $product->name }}?">@csrf @method('DELETE')<button class="link py-2" aria-label="Xóa {{ $product->name }}">Xóa</button></form></div></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ auth()->user()->isAdmin() ? 5 : 4 }}" class="col-span-full py-10 text-center">Không có món nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $products->links() }}</div>
@endsection
