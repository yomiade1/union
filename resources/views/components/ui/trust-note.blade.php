{{-- One line of safety copy (ui-copy.md §7) with a lock or shield icon. --}}
@props(['icon' => 'lock'])
<p {{ $attributes->class(['trust']) }}><x-ui.icon :name="$icon === 'shield' ? 'shield' : 'lock'" size="sm" /><span>{{ $slot }}</span></p>
