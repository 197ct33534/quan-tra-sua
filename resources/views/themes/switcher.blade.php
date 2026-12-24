<details class="switcher">
    <summary><span aria-hidden="true">@foreach(array_slice(config("themes.$themeKey.swatches"), 0, 3) as $color)<i style="background: {{ $color }}"></i>@endforeach</span>Giao diện · {{ config("themes.$themeKey.name") }}</summary>
    <div>
        @foreach(config('themes') as $key => $option)
            <a href="{{ route('themes.preview', $key) }}" @if($key === $themeKey) aria-current="true" @endif><span aria-hidden="true">@foreach(array_slice($option['swatches'], 0, 3) as $color)<i style="background: {{ $color }}"></i>@endforeach</span>{{ $option['name'] }}</a>
        @endforeach
        <hr>
        <a href="{{ route('themes.index') }}">Xem tất cả cạnh nhau</a>
        @if(session()->has('theme'))<a href="{{ route('themes.preview', 'thoat') }}">Về giao diện của quán</a>@endif
    </div>
</details>
