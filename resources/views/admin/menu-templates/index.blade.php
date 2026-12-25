@extends('layouts.admin')

@section('title', 'Mẫu theo ngành')
@section('heading', 'Mẫu theo ngành')

@section('actions')
    <a href="{{ route('admin.products.index') }}" class="btn btn-line"><x-icon name="back" />Món</a>
@endsection

@section('content')
<div class="max-w-4xl space-y-4">
    <p>Bạn chọn mẫu gần với quán nhất. Trang sau cho xem trước, sửa giá và bỏ những món không bán. Thực đơn đang có không bị sửa.</p>
    <ul class="grid gap-4 sm:grid-cols-2">
        @foreach($templates as $key => $template)
            @php($products = collect($template['categories'])->flatMap(fn ($category) => $category['products']))
            <li>
                <a href="{{ route('admin.menu-templates.show', $key) }}" class="panel block h-full p-5 hover:bg-mist">
                    <h2 class="text-xl">{{ $template['name'] }}</h2>
                    <p class="mt-1"><b class="font-semibold">{{ $products->count() }} món:</b> {{ $products->pluck('name')->join(', ') }}</p>
                    <p class="mt-2 text-sm text-ink-soft">Khách được hỏi: {{ collect($template['groups'])->pluck('name')->join(', ') }}</p>
                </a>
            </li>
        @endforeach
    </ul>
</div>
@endsection
