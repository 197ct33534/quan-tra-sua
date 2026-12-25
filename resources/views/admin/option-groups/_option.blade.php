@php
    $raw = $option->getAttributes();
    $name = fn (string $column) => $field('options')."[$key][$column]";
    $messages = collect(['name', 'price', 'label', 'sort_order', 'is_available'])->flatMap(fn ($column) => $errors->get("{$dot}options.$key.$column"))->unique();
@endphp
<div class="grid grid-cols-[1fr_1fr_4.5rem] items-end gap-x-2 gap-y-1.5 rounded-lg bg-mist p-3 @min-[46rem]:grid-cols-[minmax(0,1.3fr)_8rem_minmax(0,1fr)_4.5rem_auto]" data-option @if($option->id) data-saved="{{ $raw['name'] ?? '' }}" @endif>
    @if($option->id)<input type="hidden" name="{{ $name('id') }}" value="{{ $option->id }}">@endif
    <label class="text-sm font-medium @max-[46rem]:col-span-full">Tên<input name="{{ $name('name') }}" maxlength="255" value="{{ $raw['name'] ?? '' }}" class="field" required @error("{$dot}options.$key.name") aria-invalid="true" @enderror @if($key === 'moi') autofocus @endif></label>
    <label class="text-sm font-medium">Cộng thêm (đ)<input name="{{ $name('price') }}" type="number" min="0" max="999999999" step="1000" inputmode="numeric" value="{{ $raw['price'] ?? 0 }}" class="field" required data-extra @error("{$dot}options.$key.price") aria-invalid="true" @enderror></label>
    <label class="text-sm font-medium">Chữ in trên tem<input name="{{ $name('label') }}" maxlength="40" value="{{ $raw['label'] ?? '' }}" placeholder="Như tên" class="field" @error("{$dot}options.$key.label") aria-invalid="true" @enderror></label>
    <label class="text-sm font-medium">Thứ tự<input name="{{ $name('sort_order') }}" type="number" min="0" inputmode="numeric" value="{{ $raw['sort_order'] ?? 0 }}" class="field" data-order @error("{$dot}options.$key.sort_order") aria-invalid="true" @enderror></label>
    <button type="button" class="btn btn-line @max-[46rem]:order-last @max-[46rem]:col-start-3 @max-[46rem]:px-2" data-remove-option data-js>Bỏ</button>
    <div class="col-span-full flex flex-wrap items-center gap-x-6 text-sm @max-[46rem]:col-span-2 @max-[46rem]:gap-x-3">
        <label class="switch"><input type="checkbox" name="{{ $name('is_available') }}" value="1" @checked($option->is_available)><i aria-hidden="true"></i>Còn bán</label>
        <label class="flex min-h-11 cursor-pointer items-center gap-2" data-default><input type="radio" name="{{ $field('default') }}" value="{{ $key }}" class="size-5 accent-ink" @checked($default === $key)>Chọn sẵn</label>
        @if($own)<output class="font-semibold text-ink-soft" data-total></output>@endif
    </div>
    @foreach($messages as $message)<p class="field-error col-span-full mt-0">{{ $message }}</p>@endforeach
</div>
