@extends('layouts.admin')

@section('title', 'Thêm nhóm lựa chọn')
@section('heading', 'Thêm nhóm lựa chọn')

@section('content')
<form action="{{ route('admin.option-groups.store') }}" method="POST" autocomplete="off">
    @csrf
    @include('admin.option-groups._form', ['submit' => 'Thêm nhóm'])
</form>
@endsection
