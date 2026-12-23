@extends('layouts.app')

@section('title', 'Đăng nhập')

@section('content')
<div class="grid lg:min-h-[calc(100vh-4rem)] lg:grid-cols-2">
    <div class="relative hidden overflow-hidden bg-taro lg:block lg:border-r-(length:--stroke) lg:border-edge" aria-hidden="true">
        <img src="{{ asset('images/og-default.jpg') }}" alt="" width="1200" height="630" class="absolute inset-y-0 right-0 h-full w-full object-cover object-right">
    </div>
    <div class="mx-auto w-full max-w-md self-center px-4 py-10">
        <h1 class="text-4xl lg:text-5xl">Đăng nhập</h1>
        <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5">
            @csrf
            <x-input name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-input name="password" label="Mật khẩu" type="password" autocomplete="current-password" required />
            <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="remember" value="1" class="size-5 accent-ink" @checked(old('remember'))>Nhớ đăng nhập trên máy này</label>
            <button class="btn btn-go w-full py-3 text-lg">Đăng nhập</button>
        </form>
        <p class="mt-6">Chưa có tài khoản? <a href="{{ route('register') }}" class="link">Tạo tài khoản</a></p>
        <p class="mt-2">Đặt món không cần tài khoản. <a href="{{ route('menu') }}" class="link">Xem thực đơn</a></p>
    </div>
</div>
@endsection
