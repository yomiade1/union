{{-- Integer kobo formatted as ₦1,680. `strike` shows a normal price struck through. --}}
@props(['kobo', 'strike' => false])
@if ($strike)
    <s {{ $attributes->class(['strike', 'num']) }}><span class="sr">{{ __('core.ui.money.normal_price') }} </span>{{ money((int) $kobo)->format() }}</s>
@else
    <span {{ $attributes->class(['num']) }}>{{ money((int) $kobo)->format() }}</span>
@endif
