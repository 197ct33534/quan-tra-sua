{{--
    Một nhóm của mẫu: $g là khóa, $row là một dòng của MenuDraft::groups().
    Các ô `use` tắt `autocomplete`: trình duyệt khôi phục nút tròn theo thứ tự chứ không theo giá trị, nên bấm lùi sau khi
    có thêm nhóm trùng tên thì "Tạo nhóm mới" thành chọn nhầm nhóm đó.
--}}
@php
    $rules = fn ($group) => ($group->is_multiple ? 'Chọn nhiều'.($group->max_select ? ", tối đa {$group->max_select}" : '') : 'Chọn một').($group->is_required ? ' · bắt buộc' : '');
    $choices = fn ($group) => $group->options->map(function ($option) {
        $notes = implode(', ', array_filter([$option->is_default ? 'chọn sẵn' : '', $option->is_available ? '' : 'hết']));

        return $option->name.($option->price ? ' +'.number_format($option->price, 0, ',', '.').'đ' : '').($notes ? " ($notes)" : '');
    })->join(', ') ?: 'chưa có lựa chọn nào';
    $group = $row['group'];
    // Nhóm đang chọn vừa bị xóa hay đổi tên thì không còn trùng tên, nhưng vẫn phải hỏi lại chứ không coi là đã bỏ.
    $asking = $row['matches']->isNotEmpty() || $row['use'] === null;
    $count = $row['matches']->count();
    // Nhóm chỉ vài món dùng thì nói rõ món nào, nhất là khi mẫu có hai nhóm cùng tên.
    $items = collect($template['categories'])->flatMap(fn ($category) => $category['products']);
    $users = $items->filter(fn ($item) => in_array($g, $item['groups'], true));
@endphp
<fieldset id="nhom-{{ $g }}" class="group mt-3 border-t border-line pt-2">
    <legend class="sr-only">{{ $group->name }}</legend>
    @if(! $asking)
        <input type="hidden" name="groups[{{ $g }}][use]" autocomplete="off" value="none">
    @endif
    <div class="flex flex-wrap items-center gap-x-3">
        @if($asking)
            <h3 class="flex min-h-11 items-center font-sans text-base font-semibold tracking-normal">{{ $group->name }}</h3>
        @else
            <label class="flex min-h-11 cursor-pointer items-center gap-3 font-semibold"><input type="checkbox" name="groups[{{ $g }}][use]" autocomplete="off" value="new" class="size-5 shrink-0 accent-ink" @checked($row['use'] === 'new') @error("groups.$g.use") aria-invalid="true" aria-describedby="nhom-{{ $g }}-loi" @enderror>{{ $group->name }}</label>
        @endif
        <span class="text-sm text-ink-soft">{{ $rules($group) }} · {{ $row['own'] ? 'riêng từng món' : 'dùng chung' }}</span>
    </div>
    @if($users->count() < $items->count())<p class="text-sm text-ink-soft">Dùng cho: {{ \App\Support\Text::names($users->pluck('name')) }}</p>@endif
    @error("groups.$g.use")<p class="field-error mt-0" id="nhom-{{ $g }}-loi">{{ $message }}</p>@enderror
    @if($asking)
        @if($count)<p>{{ $count > 1 ? "Quán đã có $count nhóm cùng tên" : 'Quán đã có nhóm cùng tên, nội dung '.($row['same'] ? 'giống mẫu' : 'khác mẫu') }}</p>@endif
        <p class="font-semibold text-sate-ink group-has-[[type=radio]:checked]:hidden" data-ask="{{ $g }}" @if(! $row['needed'] || $row['use'] !== null) hidden @endif>Bạn chọn một cách nhé.</p>
        @foreach($row['matches'] as $match)
            @php($warning = $row['warnings'][$match->id] ?? null)
            @php($described = array_filter([$errors->has("groups.$g.use") ? "nhom-$g-loi" : null, $warning ? "nhom-$g-{$match->id}" : null]))
            <div>
                <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2.5"><input type="radio" name="groups[{{ $g }}][use]" autocomplete="off" value="{{ $match->id }}" class="mt-0.5 size-5 shrink-0 accent-ink" @checked($row['use'] === $match->id) @error("groups.$g.use") aria-invalid="true" @enderror @if($described) aria-describedby="{{ implode(' ', $described) }}" @endif><span class="min-w-0">Dùng nhóm đang có: {{ $choices($match) }} @if($count > 1 || ! $row['same'])<span class="block text-sm text-ink-soft">{{ $rules($match) }}</span>@endif</span></label>
                @if($warning)<p id="nhom-{{ $g }}-{{ $match->id }}" class="mb-1 ml-8 w-fit rounded bg-yolk px-1.5 text-sm font-medium">{{ $warning }}</p>@endif
            </div>
        @endforeach
        <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2.5"><input type="radio" name="groups[{{ $g }}][use]" autocomplete="off" value="new" class="mt-0.5 size-5 shrink-0 accent-ink" @checked($row['use'] === 'new') @error("groups.$g.use") aria-invalid="true" aria-describedby="nhom-{{ $g }}-loi" @enderror><span class="min-w-0">Tạo nhóm mới<span class="group-has-[[value=new]:checked]:hidden">: {{ $choices($group) }}</span></span></label>
    @else
        <p class="pl-8 group-has-[[value=new]:checked]:hidden">{{ $choices($group) }}</p>
    @endif
    {{-- Chỉ hiện ô nhập khi nhóm này sẽ được tạo: sửa giá ở đây không đổi gì ở nhóm quán đang có. --}}
    <div class="space-y-1 pb-1 pl-8 group-[:not(:has([value=new]:checked))]:hidden">
        @if($count)
            <div class="max-w-md pb-2">
                <label class="label" for="nhom-{{ $g }}-ten">Tên nhóm mới</label>
                <input name="groups[{{ $g }}][name]" id="nhom-{{ $g }}-ten" value="{{ $row['name'] }}" maxlength="60" class="field" @error("groups.$g.name") aria-invalid="true" @enderror aria-describedby="nhom-{{ $g }}-ten-help">
                <div id="nhom-{{ $g }}-ten-help">
                    @error("groups.$g.name")<p class="field-error">{{ $message }}</p>@enderror
                    <p class="hint">Khách sẽ đọc tên này.</p>
                </div>
            </div>
        @endif
        <div class="grid gap-x-10 gap-y-1.5 sm:grid-cols-2">
            @foreach($group->options as $o => $option)
                @php($id = "nhom-$g-gia-$o")
                <div>
                    <div class="flex items-center gap-2">
                        <span class="min-w-0 grow"><label for="{{ $id }}">{{ $option->name }}<span class="sr-only">, phụ thu của nhóm {{ $group->name }}</span></label>@if($option->is_default) <span class="rounded bg-matcha px-1.5 text-sm font-medium whitespace-nowrap">Chọn sẵn</span>@endif</span>
                        <span aria-hidden="true">+</span>
                        <input type="number" min="0" step="1" inputmode="numeric" name="groups[{{ $g }}][prices][{{ $o }}]" id="{{ $id }}" value="{{ $row['prices'][$o] }}" class="field w-28 shrink-0 text-right" @error("groups.$g.prices.$o") aria-invalid="true" aria-describedby="{{ $id }}-loi" @enderror>
                        <span aria-hidden="true">đ</span>
                    </div>
                    @error("groups.$g.prices.$o")<p class="field-error" id="{{ $id }}-loi">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
    </div>
    @if($asking)
        <label class="flex min-h-11 cursor-pointer items-start gap-3 py-2.5"><input type="radio" name="groups[{{ $g }}][use]" autocomplete="off" value="none" class="mt-0.5 size-5 shrink-0 accent-ink" @checked($row['use'] === 'none') @error("groups.$g.use") aria-invalid="true" aria-describedby="nhom-{{ $g }}-loi" @enderror>Không dùng</label>
    @endif
</fieldset>
