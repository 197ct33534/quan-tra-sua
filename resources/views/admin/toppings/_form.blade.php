<div class="panel max-w-xl space-y-5 p-5">
    <x-input name="name" label="Tên topping" :value="$topping->name" required />
    <x-input name="price" label="Giá (đ)" type="number" min="0" step="1000" inputmode="numeric" :value="$topping->price ?? 0" required />
    @include('admin.partials.toggle', ['name' => 'is_active', 'label' => 'Đang bán', 'checked' => $topping->is_active ?? true])
</div>
<div class="save-actions mt-5 flex gap-2"><button class="btn btn-go">{{ $submit }}</button><a href="{{ route('admin.toppings.index') }}" class="btn btn-line">Hủy</a></div>
