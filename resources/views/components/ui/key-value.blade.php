{{-- A definition list with dashed rules, for receipts and details. `items` is label => value. --}}
@props(['items'])
<dl {{ $attributes->class(['kv']) }}>
    @foreach ($items as $key => $value)
        <div><dt>{{ $key }}</dt><dd>{{ $value }}</dd></div>
    @endforeach
</dl>
