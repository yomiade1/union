{{-- A filter that toggles (aria-pressed), with a tick when on. --}}
@props(['pressed' => false])
<button type="button" {{ $attributes->class(['chip'])->merge(['aria-pressed' => $pressed ? 'true' : 'false']) }}><x-ui.icon name="check" size="sm" />{{ $slot }}</button>
