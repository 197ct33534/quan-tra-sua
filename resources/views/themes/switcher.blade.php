@if($settings->canPreviewTheme() && (app()->environment('demo') || session()->has('theme')))
    @php($current = $settings->theme())
    <details class="switcher" data-menu>
        <summary><span aria-hidden="true">@foreach(array_slice(config("themes.$current.swatches"), 0, 3) as $color)<i style="background: {{ $color }}"></i>@endforeach</span><b class="sr-only sm:not-sr-only">Giao diện:</b>{{ config("themes.$current.name") }}</summary>
        <div>
            @foreach(config('themes') as $key => $option)
                <a href="{{ route('themes.preview', $key) }}" @if($key === $current) aria-current="true" @endif><span aria-hidden="true">@foreach(array_slice($option['swatches'], 0, 3) as $color)<i style="background: {{ $color }}"></i>@endforeach</span>{{ $option['name'] }}</a>
            @endforeach
            <hr>
            <a href="{{ route('themes.index') }}">Xem tất cả cạnh nhau</a>
            @if(session()->has('theme'))<a href="{{ route('themes.preview', 'thoat') }}">Về giao diện của quán</a>@endif
        </div>
    </details>
@endif
