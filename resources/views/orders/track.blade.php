@extends('layouts.app')

@section('title', 'Tra cứu đơn')

@section('content')
<div class="mx-auto max-w-xl px-4 py-10 lg:py-16">
    <h1 class="text-4xl lg:text-6xl">Đơn của bạn tới đâu rồi?</h1>
    <p class="mt-4 text-lg">Nhập mã đơn và số điện thoại lúc đặt.</p>
    <form action="{{ route('track.store') }}" method="POST" class="mt-8 space-y-5">
        @csrf
        <x-input name="order_code" label="Mã đơn" placeholder="ORD-20261223-AB12" autocapitalize="characters" required />
        <x-input name="phone" label="Số điện thoại" type="tel" inputmode="tel" autocomplete="tel" required />
        <button class="btn btn-go w-full py-3 text-lg">Xem đơn</button>
    </form>
</div>
@endsection
