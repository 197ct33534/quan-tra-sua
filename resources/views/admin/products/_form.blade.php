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
            @include('admin.partials.toggle', ['name' => 'has_options', 'label' => 'Đồ uống: khách chọn size, đường, đá, topping', 'checked' => $product->has_options ?? false])
            <p class="hint">Tắt nếu là đồ ăn, khi đó khách chọn độ cay.</p>
            <fieldset id="sizes" class="@container mt-5 min-w-0 space-y-3">
                <legend class="label">Các size</legend>
                @foreach((array) old('sizes', $product->sizes->toArray()) as $index => $size)
                    @include('admin.products.size')
                @endforeach
                <template>@include('admin.products.size', ['index' => 'INDEX', 'size' => []])</template>
                <button type="button" id="add-size" class="btn btn-line"><x-icon name="plus" />Thêm size</button>
            </fieldset>
        </section>
    </div>
    <div class="grid items-start gap-5 sm:grid-cols-2 xl:grid-cols-1">
        <section class="panel p-5">
            <label class="label" for="product-image">Ảnh món</label>
            <img id="product-image-preview" src="{{ $product->image_url }}" alt="Ảnh hiện tại" width="280" height="280" class="aspect-square w-full max-w-80 rounded-lg object-cover">
            <input type="file" name="image" id="product-image" accept="image/*" class="mt-3 w-full text-sm file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-ink file:px-4 file:font-semibold file:text-white">
            @error('image')<p class="field-error">{{ $message }}</p>@enderror
            <p class="hint">Ảnh vuông là đẹp nhất, tối đa 2 MB.</p>
        </section>
        <section class="panel flex flex-col p-5">
            @include('admin.partials.toggle', ['name' => 'is_available', 'label' => 'Đang bán', 'checked' => $product->is_available ?? true])
            @include('admin.partials.toggle', ['name' => 'is_featured', 'label' => 'Món nổi bật', 'checked' => $product->is_featured ?? false])
            <p class="hint">Món nổi bật lên trang chủ khi quán chưa đủ số liệu bán chạy.</p>
        </section>
    </div>
</div>
<div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">{{ $submit }}</button><a href="{{ route('admin.products.index') }}" class="btn btn-line">Hủy</a></div>
