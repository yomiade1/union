{{-- A radio or checkbox drawn as a full-width row: optional lead (slot `lead`, such as a tile), title, meta and a trailing price or icon (slot `trail`). --}}
@props(['name', 'value', 'title', 'meta' => null, 'type' => 'radio', 'checked' => false])
<label class="opt">
    <input type="{{ $type === 'checkbox' ? 'checkbox' : 'radio' }}" {{ $attributes->merge(['name' => $name, 'value' => $value, 'checked' => $checked]) }}>
    @isset($lead){{ $lead }}@endisset
    <span class="li-b"><span class="li-t">{{ $title }}</span>@if ($meta !== null)<span class="li-m">{{ $meta }}</span>@endif</span>
    @isset($trail)<span class="li-x">{{ $trail }}</span>@endisset
</label>
