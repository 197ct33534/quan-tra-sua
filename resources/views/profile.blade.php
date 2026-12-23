@extends('layouts.app')

@section('title', 'Tài khoản')

@section('content')
@php($user = auth()->user())
<div class="mx-auto max-w-5xl px-4 py-8 lg:px-8 lg:py-12">
    <h1 class="text-4xl lg:text-6xl">Tài khoản</h1>
    <div class="mt-8 grid gap-10 lg:grid-cols-2">
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-5">
            @csrf @method('PUT')
            <h2 class="text-2xl">Thông tin nhận món</h2>
            <p>Điền sẵn khi bạn đặt hàng. Email đăng nhập: {{ $user->email }}</p>
            <x-input name="name" label="Họ tên" :value="$user->name" autocomplete="name" required />
            <x-input name="phone" label="Số điện thoại" type="tel" :value="$user->phone" autocomplete="tel" required />
            <x-input name="address" label="Địa chỉ" :value="$user->address" autocomplete="street-address" />
            <button class="btn btn-ink">Lưu thông tin</button>
        </form>
        <form method="POST" action="{{ route('profile.password') }}" class="space-y-5">
            @csrf @method('PUT')
            <h2 class="text-2xl">Đổi mật khẩu</h2>
            <x-input name="current_password" label="Mật khẩu hiện tại" type="password" autocomplete="current-password" required />
            <x-input name="password" label="Mật khẩu mới" type="password" autocomplete="new-password" hint="Ít nhất 6 ký tự." required />
            <x-input name="password_confirmation" label="Nhập lại mật khẩu mới" type="password" autocomplete="new-password" required />
            <button class="btn btn-ink">Đổi mật khẩu</button>
        </form>
    </div>
</div>
@endsection
