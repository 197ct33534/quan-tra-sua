<div class="grid grid-cols-2 items-end gap-2 rounded-lg bg-mist p-3 sm:grid-cols-[5rem_1fr_1fr_5rem_auto]" data-size>
    <label class="text-sm font-medium">Mã<input name="sizes[{{ $index }}][code]" maxlength="8" value="{{ $size['code'] ?? '' }}" placeholder="M" class="field" required></label>
    <label class="text-sm font-medium">Tên<input name="sizes[{{ $index }}][label]" value="{{ $size['label'] ?? '' }}" placeholder="Vừa (M)" class="field" required></label>
    <label class="text-sm font-medium">Cộng thêm (đ)<input name="sizes[{{ $index }}][price]" type="number" min="0" step="1000" value="{{ $size['price'] ?? 0 }}" class="field" required></label>
    <label class="text-sm font-medium">Thứ tự<input name="sizes[{{ $index }}][sort_order]" type="number" min="0" value="{{ $size['sort_order'] ?? 0 }}" class="field" required></label>
    <button type="button" class="btn btn-line" data-remove-size>Bỏ</button>
</div>
