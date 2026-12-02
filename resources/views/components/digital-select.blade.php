@props(['name', 'label', 'value' => null, 'options', 'required' => true])
<div class="min-w-0">
    <label for="{{ $name }}" class="zems-input-label">{{ $label }} @if($required)<span class="text-rose-600">*</span>@endif</label>
    <select id="{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes->class(['zems-input']) }}>
        <option value="">Select an answer</option>
        @foreach($options as $key => $text)
        <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @error($name)<p class="text-xs text-rose-700 mt-1">{{ $message }}</p>@enderror
</div>
