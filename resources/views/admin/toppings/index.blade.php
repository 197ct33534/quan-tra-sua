@extends('layouts.admin')

@section('title', 'Topping')
@section('heading', 'Topping')

@section('actions')
    @if(auth()->user()->isAdmin())<a href="{{ route('admin.toppings.create') }}" class="btn btn-ink"><x-icon name="plus" />Thêm topping</a>@endif
@endsection

@section('content')
<div class="panel max-w-3xl">
    <table class="grid-table catalog-table">
        <thead class="max-md:sr-only"><tr><th scope="col">Topping</th><th scope="col" class="text-right">Giá</th><th scope="col">Còn bán</th>@if(auth()->user()->isAdmin())<th scope="col"><span class="sr-only">Thao tác</span></th>@endif</tr></thead>
        <tbody>
            @forelse($toppings as $topping)
                <tr>
                    <td class="font-semibold">{{ $topping->name }}</td><td class="money text-right">@vnd($topping->price)</td>
                    <td>@include('admin.partials.switch', ['name' => 'Còn bán '.$topping->name, 'url' => route('admin.toppings.availability', $topping), 'field' => 'active', 'on' => 'Còn', 'off' => 'Hết', 'checked' => $topping->is_active])</td>
                    @if(auth()->user()->isAdmin())<td><div class="flex flex-wrap justify-end gap-x-4"><a href="{{ route('admin.toppings.edit', $topping) }}" class="link py-2" aria-label="Sửa {{ $topping->name }}">Sửa</a>
                        <form action="{{ route('admin.toppings.destroy', $topping) }}" method="POST" data-confirm="Xóa topping {{ $topping->name }}?">@csrf @method('DELETE')<button class="link py-2" aria-label="Xóa {{ $topping->name }}">Xóa</button></form></div></td>@endif
                </tr>
            @empty
                <tr><td colspan="{{ auth()->user()->isAdmin() ? 4 : 3 }}" class="col-span-full py-10 text-center">Chưa có topping nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
