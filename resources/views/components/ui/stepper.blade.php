{{-- "Step 2 of 3" eyebrow plus a progress rule. --}}
@props(['current', 'total'])
@php
    $percent = $total > 0 ? (int) round(min($current, $total) / $total * 100) : 0;
@endphp
<div {{ $attributes->class(['stepper']) }}>
    <p class="micro">{{ __('core.ui.stepper.step', ['current' => $current, 'total' => $total]) }}</p>
    <div class="bar" aria-hidden="true"><span style="--p:{{ $percent }}%"></span></div>
</div>
