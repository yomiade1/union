{{-- A ruled list (not boxed). Children are x-ui.list-item. --}}
<ul {{ $attributes->class(['list']) }}>
    {{ $slot }}
</ul>
