{{-- `form_end` phải là ô cuối cùng của form: thiếu nó nghĩa là máy chủ chưa nhận đủ. --}}
<noscript><style>[data-js] { display: none !important }</style></noscript>
<div class="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="space-y-5">
        <section class="panel space-y-5 p-5">
            <x-input name="name" label="Tên món" :value="$product->name" required />
            <div><label class="label" for="description">Mô tả ngắn</label><textarea name="description" id="description" rows="2" class="field">{{ old('description', $product->description) }}</textarea>@error('description')<p class="field-error">{{ $message }}</p>@enderror</div>
            <div class="grid gap-5 sm:grid-cols-3">
                <div><label class="label" for="category_id">Danh mục</label>
                    <select name="category_id" id="category_id" class="field" required><option value="">Chọn danh mục</option>@foreach($categories as $cat)<option value="{{ $cat->id }}" @selected(old('category_id', $product->category_id) == $cat->id)>{{ $cat->name }}</option>@endforeach</select>
                    @error('category_id')<p class="field-error">{{ $message }}</p>@enderror</div>
                <x-input name="price" label="Giá (đ)" type="number" min="0" step="1000" inputmode="numeric" :value="$product->price" required />
                <x-input name="sort_order" label="Thứ tự" type="number" min="0" :value="$product->sort_order ?? 0" hint="Số nhỏ đứng trước." />
            </div>
        </section>
        <section class="panel p-5">
            <h2 class="text-lg">Khách được chọn gì</h2>
            <p class="hint">Bật những nhóm dùng chung mà món này cần hỏi. Không bật nhóm nào thì khách chỉ chọn số lượng.</p>
            @error('groups')<p class="field-error">{{ $message }}</p>@enderror
            <ul class="mt-3 grid gap-3 lg:grid-cols-2">
                @foreach($sharedGroups as $group)
                    @php($choice = $chosenGroups[$group->id] ?? ['on' => false, 'sort_order' => $group->sort_order])
                    <li class="group flex min-h-20 items-center gap-3 rounded-lg border-[1.5px] border-line px-3 py-2 has-checked:border-ink">
                        <label class="flex min-w-0 grow cursor-pointer items-center gap-3">
                            <input type="checkbox" name="groups[{{ $group->id }}][on]" value="1" class="size-5 shrink-0 accent-ink" @checked($choice['on'])>
                            <span class="min-w-0"><b class="font-semibold">{{ $group->name }}</b><span class="line-clamp-2 text-sm text-ink-soft">{{ $group->options->pluck('name')->take(6)->join(', ') }}{{ $group->options->count() > 6 ? '…' : '' }}</span></span>
                        </label>
                        <label class="w-18 shrink-0 text-sm font-medium group-[:not(:has(:checked))]:hidden">Thứ tự<input name="groups[{{ $group->id }}][sort_order]" type="number" min="0" inputmode="numeric" value="{{ $choice['sort_order'] }}" class="field"></label>
                    </li>
                @endforeach
            </ul>
            @if($sharedGroups->isEmpty())<p class="mt-3">Quán chưa có nhóm dùng chung. Bạn tạo ở trang Lựa chọn món để gắn cho nhiều món một lần.</p>@endif
        </section>
        <section id="own-groups" class="space-y-4">
            <div><h2 class="text-lg">Lựa chọn riêng của món này</h2><p class="hint">Dùng khi giá cộng thêm khác các món còn lại, ví dụ size.</p></div>
            @foreach($ownGroups as $key => $group)
                @include('admin.products._own')
            @endforeach
            <template>@include('admin.products._own', ['key' => 'GROUP_KEY', 'group' => $blankGroup])</template>
            <button type="button" class="btn btn-line" data-add-group data-js><x-icon name="plus" />Thêm nhóm riêng</button>
        </section>
        @include('admin.partials.label-preview')
    </div>
    <div class="grid items-start gap-5 sm:grid-cols-2 xl:grid-cols-1">
        <section class="panel p-5">
            <label class="label" for="product-image">Ảnh món</label>
            <img id="product-image-preview" src="{{ $product->image_url }}" alt="Ảnh hiện tại" width="280" height="280" class="aspect-square w-full max-w-80 rounded-lg object-cover">
            <input type="file" name="image" id="product-image" accept="image/*" class="mt-3 w-full text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-ink file:px-4 file:font-semibold file:text-white">
            @error('image')<p class="field-error">{{ $message }}</p>@enderror
            <p class="hint">Ảnh vuông là đẹp nhất, tối đa 2 MB.</p>
            <fieldset class="mt-5">
                <legend class="label">Kiểu ảnh</legend>
                <div class="grid max-w-80 grid-cols-3 gap-2">
                    @foreach(\App\Models\Product::IMAGE_STYLES as $style => $label)
                        <label class="grid cursor-pointer justify-items-center gap-1 rounded-lg border-[1.5px] border-line p-2 text-center text-sm font-medium has-checked:border-ink has-checked:bg-taro has-focus-visible:outline-3 has-focus-visible:outline-offset-2">
                            <input type="radio" name="image_style" value="{{ $style }}" class="sr-only" required @checked(old('image_style', $product->image_style) === $style)>
                            <svg viewBox="0 0 48 48" class="size-12" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                                @if($style === 'cup')<path d="M13 15h22l-3 27H16zM11 15h26M25 15l3-10h5M15 25h18"/><path d="M20 36h.01M24 33h.01M28 36h.01" stroke-width="4"/>
                                @elseif($style === 'plate')<circle cx="24" cy="24" r="18"/><circle cx="24" cy="24" r="11"/>
                                @else<rect x="6" y="9" width="36" height="30" rx="3"/><circle cx="16" cy="19" r="3"/><path d="m6 34 11-9 8 7 7-6 10 8"/>@endif
                            </svg>{{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('image_style')<p class="field-error">{{ $message }}</p>@enderror
                <p class="hint">Chọn cách trang bán hàng bày ảnh món này.</p>
            </fieldset>
        </section>
        <section class="panel flex flex-col p-5">
            @include('admin.partials.toggle', ['name' => 'is_available', 'label' => 'Đang bán', 'checked' => $product->is_available ?? true])
            @include('admin.partials.toggle', ['name' => 'is_featured', 'label' => 'Món nổi bật', 'checked' => $product->is_featured ?? false])
            <p class="hint">Món nổi bật lên trang chủ khi quán chưa đủ số liệu bán chạy.</p>
        </section>
    </div>
</div>
<div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">{{ $submit }}</button><a href="{{ route('admin.products.index') }}" class="btn btn-line">Hủy</a></div>
<input type="hidden" name="form_end" value="1">
