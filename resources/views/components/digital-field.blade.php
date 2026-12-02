@props(['name', 'label', 'value' => null, 'type' => 'text', 'required' => false])
<div class="min-w-0">
    <label for="{{ $name }}" class="zems-input-label">{{ $label }} @if($required)<span class="text-rose-600">*</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" @required($required) {{ $attributes->class(['zems-input']) }}>
    @error($name)<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
</div>
