{{--
    Time left for a code (prototype "Show this at the till"): minutes and seconds, and a bar. Not announced every
    second (aria-live off); the countdown script updates the number when JavaScript runs.
--}}
@props(['seconds', 'total', 'label'])
@php($left = max(0, (int) $seconds))
<div {{ $attributes->class(['stack', 's-sm']) }}>
    <div class="row between small"><span class="muted">{{ $label }}</span><b class="num" aria-live="off" x-data="countdown" data-until="{{ now()->addSeconds($left)->toIso8601String() }}" data-template=":time" x-text="text">{{ intdiv($left, 60) }}:{{ str_pad((string) ($left % 60), 2, '0', STR_PAD_LEFT) }}</b></div>
    <x-ui.progress :value="$left" :max="max(1, (int) $total)" :label="$label" :text="''" />
</div>
