@extends('layouts.admin')

@section('title', 'Thêm món')
@section('heading', 'Thêm món')

@section('content')
<form action="{{ route('admin.products.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @include('admin.products._form', ['submit' => 'Thêm món'])
</form>
@endsection
