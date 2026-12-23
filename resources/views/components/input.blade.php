@props(['name', 'label', 'value' => null, 'hint' => null, 'type' => 'text'])
@php($id = $attributes->get('id', $name))
<div>
    <label class="label" for="{{ $id }}">{{ $label }}</label>
    <input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}" @if($type !== 'password') value="{{ old($name, $value) }}" @endif
        @error($name) aria-invalid="true" @enderror aria-describedby="{{ $id }}-help" {{ $attributes->except('id')->merge(['class' => 'field']) }}>
    <div id="{{ $id }}-help">
        @error($name)<p class="field-error">{{ $message }}</p>@enderror
        @if($hint)<p class="hint">{{ $hint }}</p>@endif
    </div>
</div>
