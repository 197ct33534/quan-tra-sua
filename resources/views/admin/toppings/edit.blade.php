@extends('layouts.admin')

@section('title', 'Sửa topping')
@section('heading', 'Sửa topping')

@section('content')
<form action="{{ route('admin.toppings.update', $topping) }}" method="POST">
    @csrf @method('PUT')
    @include('admin.toppings._form', ['submit' => 'Lưu'])
</form>
@endsection
