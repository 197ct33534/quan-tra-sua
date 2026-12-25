{{--
    Sửa một nhóm lựa chọn. $prefix: trống ở form nhóm, `own[khóa]` ở form món. $group: nhóm có `options` xếp theo khóa của form,
    có thể là bản nháp từ OptionGroupWriter::draft() nên đọc thẳng thuộc tính thô để hiện lại đúng chữ đã gõ.
--}}
@php
    $own = $prefix !== '';
    $field = fn (string $name) => $own ? "{$prefix}[$name]" : $name;
    $dot = $own ? str_replace(['[', ']'], ['.', ''], $prefix).'.' : '';
    $raw = $group->getAttributes();
    $default = $group->options->search(fn ($option) => $option->is_default);
@endphp
<div class="@container space-y-5" data-editor>
    @if($own && $group->id)<input type="hidden" name="{{ $field('id') }}" value="{{ $group->id }}">@endif
    <div class="grid grid-cols-[minmax(0,1fr)_5.5rem] items-start gap-3">
        <label class="font-semibold">{{ $own ? 'Tên nhóm riêng' : 'Tên nhóm' }}
            <input name="{{ $field('name') }}" value="{{ $raw['name'] ?? '' }}" maxlength="60" placeholder="Ví dụ: Size, Topping" class="field mt-1.5 font-normal" required @error($dot.'name') aria-invalid="true" @enderror>
        </label>
        <label class="font-semibold">Thứ tự
            <input name="{{ $field('sort_order') }}" type="number" min="0" inputmode="numeric" value="{{ $raw['sort_order'] ?? 0 }}" class="field mt-1.5 font-normal" @error($dot.'sort_order') aria-invalid="true" @enderror>
        </label>
        <div class="col-span-full -mt-3">
            @error($dot.'name')<p class="field-error">{{ $message }}</p>@enderror
            @error($dot.'sort_order')<p class="field-error">{{ $message }}</p>@enderror
            <p class="hint">Khách thấy tên này. Nhóm có số thứ tự nhỏ hiện trước.</p>
        </div>
    </div>

    <fieldset>
        <legend class="label">Khách chọn thế nào</legend>
        <div class="flex flex-wrap items-center gap-x-6 gap-y-1">
            <label class="flex min-h-11 cursor-pointer items-center gap-2"><input type="radio" name="{{ $field('is_multiple') }}" value="0" class="size-5 accent-ink" data-single @checked(! $group->is_multiple)>Chọn một</label>
            <label class="flex min-h-11 cursor-pointer items-center gap-2"><input type="radio" name="{{ $field('is_multiple') }}" value="1" class="size-5 accent-ink" @checked($group->is_multiple)>Chọn nhiều</label>
            <label class="flex min-h-11 items-center gap-2" @if(! $errors->has($dot.'max_select')) data-max @endif>Tối đa
                <input name="{{ $field('max_select') }}" type="number" min="1" max="100" inputmode="numeric" value="{{ $raw['max_select'] ?? '' }}" placeholder="Không giới hạn" class="field w-40" @error($dot.'max_select') aria-invalid="true" @enderror>
            </label>
            <label class="switch"><input type="checkbox" name="{{ $field('is_required') }}" value="1" data-required @checked($group->is_required)><i aria-hidden="true"></i>Bắt buộc chọn</label>
        </div>
        @error($dot.'is_multiple')<p class="field-error">{{ $message }}</p>@enderror
        @error($dot.'max_select')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>

    <fieldset class="min-w-0 space-y-3" data-options>
        <legend class="label">Các lựa chọn</legend>
        <p class="hint" data-default>Khách mở món sẽ thấy lựa chọn được đánh dấu "Chọn sẵn".</p>
        @foreach($group->options as $key => $option)
            @include('admin.option-groups._option')
        @endforeach
        <template>@include('admin.option-groups._option', ['key' => 'OPTION_KEY', 'option' => new \App\Models\Option, 'default' => false])</template>
        <button type="button" class="btn btn-line" data-add-option data-js><x-icon name="plus" />Thêm lựa chọn</button>
        <label class="flex min-h-11 cursor-pointer items-center gap-2" data-default><input type="radio" name="{{ $field('default') }}" value="" class="size-5 accent-ink" data-no-default @checked($default === false)>Không chọn sẵn, để khách tự chọn</label>
        @error($dot.'default')<p class="field-error">{{ $message }}</p>@enderror
        @error($dot.'options')<p class="field-error">{{ $message }}</p>@enderror
        <p class="hint"><b>Chữ in trên tem:</b> Để trống thì tem in tên lựa chọn. Chỉ nhân viên thấy chữ này; khách luôn thấy tên đầy đủ.</p>
        <p class="hint"><b>Còn bán:</b> Tắt thì khách không thấy lựa chọn đó.</p>
    </fieldset>
</div>
