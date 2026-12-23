@extends('layouts.admin')

@section('title', 'Thêm danh mục')
@section('heading', 'Thêm danh mục')

@section('content')
<form action="{{ route('admin.categories.store') }}" method="POST">
    @csrf
    @include('admin.categories._form', ['submit' => 'Thêm danh mục'])
</form>
@endsection
