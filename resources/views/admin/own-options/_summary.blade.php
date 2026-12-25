@if($ownOptions)
    <section class="panel p-5" aria-labelledby="lua-chon-rieng">
        <h2 id="lua-chon-rieng" class="text-xl">Lựa chọn riêng của món</h2>
        <p class="mt-1 text-ink-soft">Lựa chọn nào hết ở nhiều món thì bấm "Bật, tắt" để xem danh sách món rồi tắt một lượt.</p>
        <ul class="mt-2">
            @foreach($ownOptions as $row)
                @php($name = $row['group'].' · '.$row['option'])
                <li class="flex items-center gap-4 border-b border-line py-1">
                    <div class="min-w-0 grow sm:flex sm:items-center sm:justify-between sm:gap-4">
                        <p>{{ $name }}</p>
                        <p class="shrink-0 text-sm text-ink-soft">còn ở {{ $row['available'] }}/{{ $row['total'] }} món</p>
                    </div>
                    <a href="{{ route('admin.own-options.show', ['nhom' => $row['group'], 'lua_chon' => $row['option']]) }}" class="link inline-flex min-h-11 shrink-0 items-center" aria-label="Bật, tắt {{ $name }}">Bật, tắt</a>
                </li>
            @endforeach
        </ul>
    </section>
@endif
