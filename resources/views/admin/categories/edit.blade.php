@extends('layouts.admin')

@section('title', 'Sửa danh mục')
@section('heading', 'Sửa danh mục')

@section('content')
<form action="{{ route('admin.categories.update', $category) }}" method="POST">
    @csrf @method('PUT')
    @include('admin.categories._form', ['submit' => 'Lưu'])
</form>
@endsection
