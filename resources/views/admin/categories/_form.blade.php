<div class="panel max-w-2xl space-y-5 p-5">
    <x-input name="name" label="Tên danh mục" :value="$category->name" required />
    <x-input name="description" label="Mô tả ngắn" :value="$category->description" />
    <fieldset>
        <legend class="label">Màu nền trên trang bán hàng</legend>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            @foreach(\App\Models\Category::TONES as $tone => $label)
                <label class="tone-{{ $tone }} bg-tone flex min-h-20 cursor-pointer items-end gap-2 rounded-lg border-[3px] border-transparent p-3 text-sm font-semibold has-checked:border-ink has-focus-visible:outline-3 has-focus-visible:outline-offset-2"><input type="radio" name="tone" value="{{ $tone }}" class="size-4 accent-ink" @checked(old('tone', $category->tone) === $tone)>{{ $label }}</label>
            @endforeach
        </div>
        @error('tone')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>
    <x-input name="sort_order" label="Thứ tự" type="number" min="0" :value="$category->sort_order ?? 0" hint="Số nhỏ đứng trước." />
    @include('admin.partials.toggle', ['name' => 'is_active', 'label' => 'Hiện trên trang bán hàng', 'checked' => $category->is_active ?? true])
</div>
<div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">{{ $submit }}</button><a href="{{ route('admin.categories.index') }}" class="btn btn-line">Hủy</a></div>
