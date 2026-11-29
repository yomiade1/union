{{-- Group buy and setup progress: ink edge, the count in words beside it (slot or `text`). --}}
@props(['value', 'max', 'label', 'accent' => false, 'text' => null])
@php
    $percent = $max > 0 ? (int) round(min($value, $max) / $max * 100) : 0;
    $words = $text ?? __('core.ui.progress.of', ['value' => $value, 'max' => $max]);
@endphp
<div {{ $attributes->class(['stack', 's-xs']) }}>
    <div @class(['progress', 'accent' => $accent]) role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}" aria-valuetext="{{ $words }}"><span style="--p:{{ $percent }}%"></span></div>
    <p class="small muted num">{{ $words }}</p>
</div>
