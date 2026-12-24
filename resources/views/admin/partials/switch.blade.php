<label class="switch">
    <input class="availability-toggle" type="checkbox" role="switch" aria-label="{{ $name }}"
           data-url="{{ $url }}" data-field="{{ $field }}" data-on="{{ $on }}" data-off="{{ $off }}" @checked($checked)>
    <i aria-hidden="true"></i>
    <span aria-live="polite" class="availability-label min-w-8 text-sm font-medium">{{ $checked ? $on : $off }}</span>
</label>
