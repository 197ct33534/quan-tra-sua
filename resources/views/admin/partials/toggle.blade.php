{{-- Công tắc nằm trong form, gửi 0 khi tắt. --}}
<label class="switch">
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" id="{{ $name }}" value="1" @checked(old($name, $checked))>
    <i aria-hidden="true"></i><span class="font-medium">{{ $label }}</span>
</label>
