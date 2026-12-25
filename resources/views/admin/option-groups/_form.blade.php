{{-- `form_end` phải là ô cuối cùng của form: thiếu nó nghĩa là máy chủ chưa nhận đủ. --}}
<noscript><style>[data-js] { display: none !important }</style></noscript>
<div class="max-w-4xl space-y-5">
    @if($attached)
        <p class="notice bg-yolk"><x-icon name="alert" />Thay đổi này ảnh hưởng đến {{ count($attached) }} món đang dùng nhóm.</p>
    @endif
    <section class="panel p-5">
        @include('admin.option-groups._editor', ['prefix' => '', 'group' => $values])
    </section>
    @include('admin.partials.label-preview')
    <section class="panel p-5">
        <h2 class="text-lg">Áp dụng cho</h2>
        <p class="hint">Chọn những món sẽ hỏi khách câu này. Món mới gắn nhận thứ tự ở trên, món đã gắn giữ thứ tự của nó.</p>
        @error('products')<p class="field-error">{{ $message }}</p>@enderror
        @forelse($categories as $category)
            <fieldset class="mt-4 border-t border-line pt-3" data-category>
                <legend class="sr-only">{{ $category->name }}</legend>
                <div class="flex flex-wrap items-center gap-x-4">
                    <h3 class="grow font-sans text-base font-semibold tracking-normal">{{ $category->name }}</h3>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium" data-js><input type="checkbox" class="size-5 accent-ink" data-check-all aria-label="Chọn cả danh mục {{ $category->name }}">Chọn cả danh mục</label>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($category->products as $product)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 py-1"><input type="checkbox" name="products[]" value="{{ $product->id }}" class="size-5 shrink-0 accent-ink" @checked(in_array($product->id, $chosen)) @if(in_array($product->id, $attached)) data-attached @endif>{{ $product->name }}</label>
                    @endforeach
                </div>
            </fieldset>
        @empty
            <p class="mt-3">Quán chưa có món nào.</p>
        @endforelse
    </section>
</div>
<div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">{{ $submit }}</button><a href="{{ route('admin.option-groups.index') }}" class="btn btn-line">Hủy</a></div>
<input type="hidden" name="form_end" value="1">
