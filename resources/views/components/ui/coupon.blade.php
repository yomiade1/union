{{--
    The code to show at the till (prototype "Show this at the till"): the 6-digit code read digit by digit, its QR
    when there is one, the time left, and the member's first name and card ending.
--}}
@props(['code', 'qr' => null, 'seconds' => 0, 'total' => 0, 'name' => '', 'ending' => ''])
@php($digits = preg_replace('/\D/', '', (string) $code))
<div {{ $attributes->class(['stack', 's-md']) }}>
    <p class="code mono num" aria-label="{{ __('core.ui.coupon.code', ['digits' => implode(' ', str_split((string) $digits))]) }}">{{ $code }}</p>
    @if ($qr !== null)
        <div class="qrbox">{{ $qr }}</div>
    @endif
    @if ($total > 0)
        <x-ui.countdown :seconds="$seconds" :total="$total" :label="__('core.ui.coupon.new_code_in')" />
    @endif
    <p class="small muted">{{ __('core.ui.coupon.who', ['name' => $name, 'ending' => $ending]) }}</p>
</div>
