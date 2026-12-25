<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Quản trị') — {{ $settings->all()['name'] }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
@php
    $user = auth()->user();
    $nav = array_filter([
        ['admin.dashboard', 'home', 'Tổng quan', 'admin.dashboard', true],
        ['admin.orders.index', 'receipt', 'Đơn hàng', 'admin.orders.*', false],
        ['admin.reports.index', 'chart', 'Báo cáo', 'admin.reports.*', true],
        ['admin.products.index', 'cup', 'Món', ['admin.products.*', 'admin.menu-templates.*'], false],
        ['admin.option-groups.index', 'dots', 'Lựa chọn món', ['admin.option-groups.*', 'admin.own-options.*'], false],
        ['admin.categories.index', 'folder', 'Danh mục', 'admin.categories.*', true],
        ['admin.coupons.index', 'tag', 'Mã giảm giá', 'admin.coupons.*', true],
        ['admin.settings.edit', 'settings', 'Cài đặt quán', 'admin.settings.*', true],
    ], fn ($item) => ! $item[4] || $user->isAdmin());
@endphp
<body class="lg:flex">
    <a href="#noi-dung" class="btn btn-ink sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50">Tới nội dung chính</a>
    <div id="sidebar-backdrop" class="fixed inset-0 z-30 bg-ink/60 lg:hidden" hidden></div>
    <aside id="admin-sidebar" aria-label="Menu quản trị" class="on-ink fixed inset-y-0 left-0 z-40 hidden w-72 max-w-[90vw] shrink-0 flex-col bg-ink p-3 text-white [&.is-open]:flex lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-60">
        <div class="flex min-h-14 items-center">
            <a href="{{ route($user->isAdmin() ? 'admin.dashboard' : 'admin.orders.index') }}" class="flex min-h-11 min-w-0 grow items-center gap-2 px-3 font-display text-xl font-extrabold">
                <x-icon name="dots" class="size-6 shrink-0 fill-taro text-taro" /><span class="truncate">{{ $settings->all()['name'] }}</span>
            </a>
            <button type="button" id="sidebar-close" class="grid size-11 shrink-0 place-items-center rounded-lg hover:bg-white/10 lg:hidden" aria-label="Đóng menu"><x-icon name="x" /></button>
        </div>
        <nav class="mt-3 grow space-y-1 overflow-y-auto" aria-label="Quản trị">
            @foreach($nav as [$route, $icon, $label, $match])
                @php($on = request()->routeIs($match))
                <a href="{{ route($route) }}" @if($on) aria-current="page" @endif class="flex min-h-11 items-center gap-3 rounded-lg px-3 font-medium {{ $on ? 'bg-taro font-semibold text-ink' : 'hover:bg-white/10' }}"><x-icon :name="$icon" />{{ $label }}</a>
            @endforeach
        </nav>
        <div class="border-t border-white/20 pt-3">
            <a href="{{ route('home') }}" class="flex min-h-11 items-center gap-3 rounded-lg px-3 font-medium hover:bg-white/10"><x-icon name="store" />Xem trang bán hàng</a>
            <form action="{{ route('logout') }}" method="POST">@csrf<button class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left font-medium hover:bg-white/10"><x-icon name="logout" />Đăng xuất</button></form>
            <p class="truncate px-3 pt-2 text-sm text-white/75">{{ $user->name }}, {{ $user->isAdmin() ? 'chủ quán' : 'nhân viên' }}</p>
        </div>
    </aside>

    <nav class="admin-shortcuts lg:hidden" aria-label="Truy cập nhanh">
        @foreach($nav as [$route, $icon, $label, $match])
            @if(in_array($icon, ['home','receipt','cup','dots']))
                <a href="{{ route($route) }}" @if(request()->routeIs($match)) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}</a>
            @endif
        @endforeach
    </nav>
    <div id="admin-content" class="min-w-0 grow wrap-anywhere">
        <header class="flex min-h-16 flex-wrap items-center gap-2 border-b-[1.5px] border-line bg-paper px-4 py-2.5 lg:px-6">
            <button type="button" id="sidebar-toggle" class="btn btn-line w-11 px-0 lg:hidden" aria-label="Mở menu" aria-expanded="false" aria-controls="admin-sidebar"><x-icon name="menu" /></button>
            <h1 class="max-w-[calc(100%-3.25rem)] text-xl sm:text-2xl lg:max-w-full">@yield('heading', 'Quản trị')</h1>
            <div class="admin-actions ml-auto flex flex-wrap items-center gap-2">@yield('actions')</div>
        </header>
        <main id="noi-dung" class="p-4 lg:p-6">
            @if(session('success') || session('warning') || session('error') || $errors->any())
            <div class="mb-4 space-y-2" role="status">
                @if(session('success'))<p class="notice notice-ok"><x-icon name="check" />{{ session('success') }}</p>@endif
                @if(session('warning'))<p class="notice bg-sate font-semibold text-white"><x-icon name="alert" />{{ session('warning') }}</p>@endif
                @if(session('error'))<p class="notice notice-bad"><x-icon name="alert" />{{ session('error') }}</p>@endif
                @if($errors->any())<div class="notice notice-bad"><x-icon name="alert" /><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            </div>
            @endif
            @yield('content')
        </main>
    </div>
    @stack('scripts')
</body>
</html>
