@extends('layouts.app')

@section('title', 'Tạo tài khoản')

@section('content')
<div class="grid lg:min-h-[calc(100vh-4rem)] lg:grid-cols-2">
    <div class="relative hidden overflow-hidden bg-taro lg:block lg:border-r-(length:--stroke) lg:border-edge" aria-hidden="true">
        <img src="{{ asset('images/og-default.jpg') }}" alt="" width="1200" height="630" class="absolute inset-y-0 right-0 h-full w-full object-cover object-right">
    </div>
    <div class="mx-auto w-full max-w-md self-center px-4 py-10">
        <h1 class="text-4xl lg:text-5xl">Tạo tài khoản</h1>
        <p class="mt-3">Lưu địa chỉ, xem lại đơn cũ và đặt lại chỉ với một lần bấm.</p>
        <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5">
            @csrf
            <x-input name="name" label="Họ tên" autocomplete="name" required autofocus />
            <x-input name="email" label="Email" type="email" autocomplete="email" required />
            <x-input name="phone" label="Số điện thoại" type="tel" autocomplete="tel" required />
            <x-input name="address" label="Địa chỉ giao (không bắt buộc)" autocomplete="street-address" />
            <x-input name="password" label="Mật khẩu" type="password" autocomplete="new-password" hint="Ít nhất 6 ký tự." required />
            <x-input name="password_confirmation" label="Nhập lại mật khẩu" type="password" autocomplete="new-password" required />
            <button class="btn btn-go w-full py-3 text-lg">Tạo tài khoản</button>
        </form>
        <p class="mt-6">Đã có tài khoản? <a href="{{ route('login') }}" class="link">Đăng nhập</a></p>
    </div>
</div>
@endsection
