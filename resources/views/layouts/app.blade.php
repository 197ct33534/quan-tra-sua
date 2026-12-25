<!DOCTYPE html>
<html lang="vi" data-theme="{{ $settings->theme() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @php
        $shop = $settings->all();
        $themeKey = $settings->theme();
        $preview = $settings->canPreviewTheme() && (app()->environment('demo') || session()->has('theme'));
        $canonical = isset($activeCategory) ? route('menu', ['category' => $activeCategory->slug]) : url()->current();
        // Trang chủ gọi tên những gì quán đang bán, lấy từ danh mục HomeController đã nạp.
        $selling = request()->routeIs('home')
            ? $byCategory->filter(fn ($category) => $category->availableProducts->isNotEmpty())->take(3)->pluck('name')->join(', ')
            : '';
        $pageTitle = request()->routeIs('home') ? ($selling !== '' ? "$selling | " : '').'Đặt món online'
            : html_entity_decode(trim($__env->yieldContent('title', 'Đặt món online')), ENT_QUOTES, 'UTF-8');
        $fullTitle = $pageTitle.' — '.$shop['name'];
        $metaDescription = $shop['name'].'. '.$shop['slogan'];
        if (request()->routeIs('home')) {
            $metaDescription = 'Khám phá thực đơn '.($selling !== '' ? "$selling " : '').'tại '.$shop['name'].'. Chọn món, chỉnh theo ý bạn và đặt giao hoặc nhận tại quán.';
            if (filled($shop['address'])) {
                $metaDescription .= ' Địa chỉ: '.$shop['address'].'.';
            }
        } elseif (request()->routeIs('menu')) {
            $metaDescription = isset($activeCategory)
                ? $activeCategory->name.' tại '.$shop['name'].'. '.($activeCategory->description ?: 'Xem giá từng món và chọn món để đặt online.')
                : 'Thực đơn '.$shop['name'].' kèm giá từng món. Lọc theo nhóm, tìm món yêu thích và thêm vào giỏ hàng.';
        } elseif ($__env->hasSection('meta_description')) {
            $metaDescription = html_entity_decode(trim($__env->yieldContent('meta_description')), ENT_QUOTES, 'UTF-8');
        }
        $metaDescription = Str::limit(Str::squish(strip_tags($metaDescription)), 165);
        $ogTitle = html_entity_decode(trim($__env->yieldContent('og_title', $fullTitle)), ENT_QUOTES, 'UTF-8');
        $ogImage = trim($__env->yieldContent('og_image', asset('images/og-default.jpg')));
        if ($ogImage !== '' && ! str_starts_with($ogImage, 'http')) {
            $ogImage = url($ogImage);
        }
        $nav = [
            ['menu', 'Thực đơn', request()->routeIs('menu', 'products.show')],
            ['track.form', 'Tra cứu đơn', request()->routeIs('track.*')],
        ];
        if (auth()->check()) {
            $nav[] = ['orders.index', 'Đơn của tôi', request()->routeIs('orders.*')];
        }
    @endphp
    <title>{{ $fullTitle }}</title>
    @if(config('shop.google_verification'))
        <meta name="google-site-verification" content="{{ config('shop.google_verification') }}">
    @endif
    @if(request()->routeIs('home', 'menu', 'products.show'))
        @include('layouts.search-schema')
    @endif
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="theme-color" content="{{ config("themes.$themeKey.color") }}">
    @if(request()->routeIs('home', 'menu'))
        <meta name="shop-theme" content="{{ $shop['theme_revision'] }}" data-url="{{ route('themes.current') }}">
    @endif
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:site_name" content="{{ $shop['name'] }}">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:alt" content="{{ $ogTitle }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    @vite(array_merge(['resources/css/app.css'], $themeKey === 'tem' ? [] : ["resources/css/themes/$themeKey.css"], ['resources/js/app.js']))
    @stack('head')
</head>
<body class="flex min-h-screen flex-col{{ request()->routeIs('home') ? ' is-home' : '' }}">
    <a href="#noi-dung" class="btn btn-ink sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50">Tới nội dung chính</a>
    <header class="site-header sticky top-0 z-40 border-b-(length:--stroke) border-edge bg-paper">
        <div class="mx-auto flex h-16 max-w-7xl items-center gap-2 px-3 sm:px-4 lg:gap-3 lg:px-8">
            <a href="{{ route('home') }}" class="flex h-11 min-w-0 items-center gap-2 font-display text-lg font-extrabold tracking-tight sm:text-xl">
                <x-icon name="dots" class="hidden size-6 shrink-0 fill-ink min-[360px]:block" />
                <span class="truncate">{{ $shop['name'] }}</span>
            </a>
            <p class="ml-2 hidden items-center gap-2 text-sm lg:flex">
                <span class="size-2.5 rounded-full {{ $settings->isOpen() ? 'bg-[#6fae2e]' : 'bg-sate' }}" aria-hidden="true"></span>
                {{ $settings->statusText() }}
            </p>
            <nav class="ml-auto hidden shrink-0 items-center gap-1 md:flex" aria-label="Chính">
                @foreach($nav as [$route, $label, $active])
                    <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
                       class="flex h-11 items-center rounded-lg px-3 font-semibold hover:bg-mist {{ $active ? 'underline decoration-sate decoration-[3px] underline-offset-8' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <a href="{{ route('cart.index') }}" class="btn btn-ink ml-auto min-w-11 shrink-0 px-2 sm:px-3.5 md:ml-2" aria-label="Giỏ hàng">
                <x-icon name="cart" />
                <span class="hidden lg:inline">Giỏ hàng</span>
                <span data-cart-count class="money min-w-6 rounded bg-yolk px-1.5 text-center text-sm font-bold leading-6 text-ink" @if($cartCount === 0) hidden @endif>{{ $cartCount }}</span>
            </a>
            <details class="relative {{ auth()->check() || $preview ? '' : 'md:hidden' }}" data-menu>
                <summary class="flex h-11 w-11 items-center justify-center rounded-lg hover:bg-mist" aria-label="Mở menu">
                    <x-icon name="menu" class="size-6 {{ auth()->check() ? 'md:hidden' : '' }}" />
                    @auth<x-icon name="user" class="hidden size-6 md:block" />@endauth
                </summary>
                <div class="absolute right-0 top-13 max-h-[calc(100dvh-5rem)] w-72 max-w-[calc(100vw-1.5rem)] overflow-y-auto overscroll-contain rounded-lg border-(length:--stroke) border-edge bg-paper p-2 shadow-lg">
                    <div class="md:hidden">
                        @foreach($nav as [$route, $label, $active])
                            <a href="{{ route($route) }}" class="flex min-h-11 items-center rounded px-3 font-semibold hover:bg-mist">{{ $label }}</a>
                        @endforeach
                        <hr class="my-2 border-line">
                    </div>
                    @auth
                        <p class="truncate px-3 py-2 text-sm text-ink-soft">{{ auth()->user()->name }}</p>
                        @if(auth()->user()->canOperate())
                            <a href="{{ route('admin.dashboard') }}" class="flex min-h-11 items-center rounded px-3 font-semibold hover:bg-mist">Trang quản trị</a>
                        @endif
                        <a href="{{ route('profile.edit') }}" class="flex min-h-11 items-center rounded px-3 font-semibold hover:bg-mist">Tài khoản</a>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button class="flex min-h-11 w-full items-center rounded px-3 text-left font-semibold hover:bg-mist">Đăng xuất</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="flex min-h-11 items-center rounded px-3 font-semibold hover:bg-mist">Đăng nhập</a>
                        <a href="{{ route('register') }}" class="flex min-h-11 items-center rounded px-3 font-semibold hover:bg-mist">Tạo tài khoản</a>
                    @endauth
                    @includeWhen($preview, 'themes.switcher')
                </div>
            </details>
            @guest
                @unless($preview)<a href="{{ route('login') }}" class="hidden h-11 shrink-0 items-center rounded-lg px-3 font-semibold hover:bg-mist md:flex">Đăng nhập</a>@endunless
            @endguest
        </div>
    </header>

    @if($preview && session()->has('theme') && auth()->user()?->isAdmin() && ! request()->routeIs('themes.index'))
        <div class="flex flex-wrap items-center justify-center gap-3 bg-mist px-4 py-3">
            <span>Đang xem thử <strong>{{ config("themes.$themeKey.name") }}</strong></span>
            <a class="link" href="{{ route('themes.preview', 'thoat') }}">Thoát xem thử</a>
            @if($themeKey !== $shop['theme'])
                @include('themes.apply')
            @endif
        </div>
    @endif

    @if(! $settings->isOpen())
        <p class="bg-yolk px-4 py-2.5 text-center font-medium">{{ $settings->closedMessage() }} Bạn vẫn xem món và chọn sẵn vào giỏ được.</p>
    @endif

    <main id="noi-dung" class="w-full grow">
        @include('partials.flash')
        @yield('content')
    </main>

    <footer class="site-footer on-ink">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 md:grid-cols-[1.4fr_1fr_1fr] lg:px-8">
            <div>
                <p class="font-display text-3xl font-extrabold tracking-tight">{{ $shop['name'] }}</p>
                @if($shop['slogan'])<p class="mt-2 max-w-sm opacity-80">{{ $shop['slogan'] }}</p>@endif
            </div>
            <div class="space-y-3">
                @if($shop['address'])<p class="flex gap-3"><x-icon name="pin" class="mt-0.5 size-5 shrink-0 opacity-70" /><a class="hover:underline" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode($shop['address']) }}" rel="noopener" target="_blank">{{ $shop['address'] }}</a></p>@endif
                @if($shop['phone'])<p class="flex gap-3"><x-icon name="phone" class="mt-0.5 size-5 shrink-0 opacity-70" /><a class="-my-2.5 inline-flex min-h-11 items-center hover:underline" href="tel:{{ $shop['phone'] }}">{{ $shop['phone'] }}</a></p>@endif
                <p class="flex gap-3"><x-icon name="clock" class="mt-0.5 size-5 shrink-0 opacity-70" />Mở cửa {{ $shop['opens_at'] }} – {{ $shop['closes_at'] }} mỗi ngày</p>
            </div>
            <ul class="font-medium">
                <li><a class="inline-flex min-h-11 items-center hover:underline" href="{{ route('menu') }}">Thực đơn</a></li>
                <li><a class="inline-flex min-h-11 items-center hover:underline" href="{{ route('track.form') }}">Tra cứu đơn</a></li>
                @if($shop['facebook'])<li><a class="inline-flex min-h-11 items-center hover:underline" href="{{ $shop['facebook'] }}" rel="noopener" target="_blank">Facebook</a></li>@endif
                @if($shop['instagram'])<li><a class="inline-flex min-h-11 items-center hover:underline" href="{{ $shop['instagram'] }}" rel="noopener" target="_blank">Instagram</a></li>@endif
                @if($shop['zalo'])<li><a class="inline-flex min-h-11 items-center hover:underline" href="{{ $shop['zalo'] }}" rel="noopener" target="_blank">Zalo</a></li>@endif
            </ul>
        </div>
    </footer>
    @includeWhen(request()->routeIs('home', 'menu') && view()->exists("themes.$themeKey.dock"), "themes.$themeKey.dock")
    @if(request()->routeIs('home', 'menu') && !view()->exists("themes.$themeKey.dock"))
        <a class="basket-strip" href="{{ route('cart.index') }}" @if(!$cartCount) hidden @endif>
            <x-icon name="cart" />
            <span>Xem giỏ <span data-cart-count>{{ $cartCount }}</span></span>
            <span class="ml-auto text-right"><small class="block font-normal">Tiền món</small><b data-subtotal>@vnd(app(\App\Services\CartService::class)->subtotal())</b></span>
        </a>
    @endif
    <div class="toast" id="toast" role="status" aria-live="polite" hidden></div>
    @stack('scripts')
</body>
</html>
