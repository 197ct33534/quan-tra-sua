@extends('layouts.admin')

@section('title', 'Sửa nhóm lựa chọn')
@section('heading', 'Sửa nhóm '.$group->name)

@section('content')
<form action="{{ route('admin.option-groups.update', $group) }}" method="POST" autocomplete="off" data-removed="{{ json_encode($removed) }}" @if($attached) data-in-use @endif>
    @csrf @method('PUT')
    <input type="hidden" name="version" value="{{ is_string($version) ? $version : '' }}">
    @include('admin.option-groups._form', ['submit' => 'Lưu'])
</form>
@endsection
