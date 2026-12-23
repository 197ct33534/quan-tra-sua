@extends('layouts.admin')

@section('title', 'Thêm topping')
@section('heading', 'Thêm topping')

@section('content')
<form action="{{ route('admin.toppings.store') }}" method="POST">
    @csrf
    @include('admin.toppings._form', ['submit' => 'Thêm topping'])
</form>
@endsection
