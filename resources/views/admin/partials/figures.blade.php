{{-- Các chỉ số phụ cạnh khối doanh thu. Mỗi dòng: icon, label, value, rồi now và before để so, hoặc note. --}}
<section class="panel figures">
    @isset($against)<h2>So với {{ $against }}</h2>@endisset
    <dl>
        @foreach($figures as $figure)
            <div class="figure">
                <span class="figure-icon"><x-icon :name="$figure['icon']" /></span>
                <dt>{{ $figure['label'] }}</dt>
                <dd class="figure-value">{{ $figure['value'] }}</dd>
                <dd class="figure-note">
                    @if(! empty($figure['before']))
                        @include('admin.partials.delta', ['now' => $figure['now'], 'before' => $figure['before'], 'past' => ''])
                    @else
                        {{ $figure['note'] ?? '' }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</section>
