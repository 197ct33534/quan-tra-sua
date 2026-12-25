@php
    // Chỉ nhắc những nhóm thực đơn thật sự có.
    $groups = $byCategory->flatMap->availableProducts->flatMap->optionGroups;
    $names = $groups->pluck('name')->unique();
    $limited = $groups->where('name', 'Topping')->contains(fn ($group) => $group->max_select !== null);
    $say = fn ($groups) => Str::ucfirst(Str::lower($groups->join(', ')));
    $taste = $names->intersect(['Size', 'Đường', 'Đá'])->sortBy(fn ($name) => array_search($name, ['Size', 'Đường', 'Đá']));
    $hasTopping = $names->contains('Topping');
    $asked = $hasTopping ? $taste->concat(['Topping']) : $taste;
    $steps = [
        ['Chọn món', 'Lọc theo nhóm hoặc gõ tên'],
        $taste->isNotEmpty() ? ['Chỉnh vị', $say($taste).' theo ý bạn'] : ['Chỉnh theo ý', 'Theo lựa chọn của từng món'],
        $hasTopping ? ['Thêm topping', $limited ? 'Chọn loại bạn thích' : 'Thêm bao nhiêu cũng được'] : ['Chọn thêm nếu thích', 'Không cần thì bỏ qua'],
        ['Nhận món', 'Giao tận nơi hoặc ghé quán'],
    ];
@endphp
<section class="relative overflow-hidden">
    <div class="mx-auto grid max-w-7xl items-center px-4 pt-10 lg:min-h-[40rem] lg:grid-cols-[1.15fr_1fr] lg:px-8 lg:pt-0">
        <div class="relative z-10">
            <h1 class="text-[clamp(3.25rem,9vw,7.5rem)] leading-[1.02] text-sate">{{ $shop['slogan'] ?: $shop['name'] }}</h1>
            <p class="mt-5 max-w-md text-lg">{{ $settings->statusText() }}. {{ $asked->isEmpty() ? 'Chọn đúng ý bạn, quán làm đúng vậy.' : $say($asked).', bạn chỉnh sao quán pha vậy.' }}</p>
            <a href="{{ route('menu') }}" class="btn mt-7 bg-[#19b892] px-8 py-3 text-lg font-bold text-[#1c0633] hover:bg-[#3fd0ad]">Chọn món ngay</a>
        </div>
        @if($hero)
            <a href="{{ route('products.show', $hero->slug) }}" class="relative mx-auto block w-full max-w-md lg:max-w-none" aria-label="{{ $hero->name }}">
                <span class="absolute inset-[9%] rounded-full bg-[#19b892]" aria-hidden="true"></span>
                <img src="{{ $hero->image_url }}" alt="" width="1024" height="1024" fetchpriority="high" class="relative aspect-square w-full object-cover {{ $hero->hasCutout() ? 'rotate-6 lg:scale-110' : 'scale-75 rounded-full' }}">
                @foreach([[4, 14, 3.2, 0], [16, 4, 2, -2], [84, 8, 2.8, -1], [92, 34, 2, -4], [2, 46, 2.2, -3], [90, 66, 3.4, -5], [8, 78, 2.6, -1], [74, 90, 1.8, -2], [30, 92, 2.2, -4], [66, 2, 1.7, -3]] as [$x, $y, $size, $delay])
                    <i class="pearl" style="left: {{ $x }}%; top: {{ $y }}%; width: {{ $size }}rem; height: {{ $size }}rem; animation-delay: {{ $delay }}s" aria-hidden="true"></i>
                @endforeach
            </a>
        @endif
    </div>
    <svg class="wave -mb-px text-[#4b0a7d]" viewBox="0 0 1440 80" preserveAspectRatio="none" fill="currentColor" aria-hidden="true"><path d="M0 50C220 0 420 0 700 36s520 40 740-6v50H0z"/></svg>
</section>

<section class="deep">
    <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 lg:px-8 lg:pb-20">
        <h2 class="text-3xl lg:text-5xl">Một ly đúng ý, bốn bước</h2>
        <ol class="mt-7 grid grid-cols-2 gap-x-4 gap-y-7 lg:grid-cols-4">
            @foreach($steps as [$step, $text])
                <li><span class="flex size-12 items-center justify-center rounded-full bg-[#19b892] font-display text-xl text-[#1c0633]">{{ $loop->iteration }}</span><p class="mt-3 text-xl font-bold">{{ $step }}</p><p class="mt-1 text-white/85">{{ $text }}</p></li>
            @endforeach
        </ol>
    </div>
</section>

@foreach($byCategory as $category)
    @continue($category->availableProducts->isEmpty())
    <section class="{{ $loop->even ? 'deep' : '' }}">
        <svg class="wave -mt-px {{ $loop->even ? 'text-mist' : 'text-[#4b0a7d]' }}" viewBox="0 0 1440 80" preserveAspectRatio="none" fill="currentColor" aria-hidden="true"><path d="M0 0h1440v28C1220 86 980 70 720 40S220 4 0 48z"/></svg>
        <div class="mx-auto max-w-7xl px-4 pb-12 pt-6 lg:px-8 lg:pb-16">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-1"><h2 class="text-4xl lg:text-6xl {{ $loop->even ? '' : 'text-sate' }}">{{ $category->name }}</h2><a href="{{ route('menu', ['category' => $category->slug]) }}" class="link py-2">Xem {{ $category->availableProducts->count() }} món</a></div>
            <div class="menu-grid">@foreach($category->availableProducts->take(4) as $product)@include('partials.product-card', ['tone' => $category->tone, 'badge' => null])@endforeach</div>
        </div>
    </section>
@endforeach
@include('themes.receive')
