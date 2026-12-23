@extends('layouts.admin')

@section('title', 'Sửa món')
@section('heading', 'Sửa món')

@section('content')
<form action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data">
    @csrf @method('PUT')
    @include('admin.products._form', ['submit' => 'Lưu'])
</form>
@endsection
