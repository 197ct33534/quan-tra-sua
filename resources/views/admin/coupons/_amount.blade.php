{{-- Ô số có đơn vị nằm trong ô và các nút chọn nhanh. $quick là giá trị => chữ trên nút. --}}
<div>
    <label class="label" for="{{ $name }}">{{ $label }}</label>
    <div class="coupon-amount">
        <input type="number" inputmode="numeric" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $value) }}" class="field" aria-describedby="{{ $name }}-help"
            min="{{ $min }}" step="{{ $step ?? 1 }}" placeholder="{{ $placeholder ?? '' }}" @required($required ?? false) @error($name) aria-invalid="true" @enderror>
        <span aria-hidden="true">{{ $unit }}</span>
    </div>
    <div id="{{ $name }}-help">
        @error($name)<p class="field-error">{{ $message }}</p>@enderror
        <p class="hint">{{ $hint }}</p>
    </div>
    <div class="coupon-quick mt-3" role="group" aria-label="Chọn nhanh {{ mb_strtolower($label) }}" data-js>
        @foreach($quick as $set => $text)<button type="button" data-set="{{ $set }}" data-for="{{ $name }}">{{ $text }}</button>@endforeach
    </div>
</div>
