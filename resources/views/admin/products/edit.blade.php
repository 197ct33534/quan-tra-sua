@extends('layouts.admin')

@section('title', 'Sửa món')
@section('heading', 'Sửa món')

@section('actions')
    <a href="{{ route('admin.products.create', ['giong' => $product->id]) }}" class="btn btn-line">Thêm món giống món này</a>
@endsection

@section('content')
<form action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data" autocomplete="off" data-removed="{{ json_encode($removed) }}" data-in-use>
    @csrf @method('PUT')
    <input type="hidden" name="version" value="{{ is_string($version) ? $version : '' }}">
    @include('admin.products._form', ['submit' => 'Lưu'])
</form>
@endsection
