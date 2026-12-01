{{-- The prototype's "How to confirm" segmented control, drawn as two links (one page each), so it works without JavaScript. --}}
@props(['current', 'payslipEnabled'])
<nav class="seg" aria-label="{{ __('members.verify.how') }}">
    <a href="{{ route('members.join.prove') }}" @if ($current === 'staff_no') aria-current="page" @endif>{{ __('members.verify.by_staff_no') }}</a>
    @if ($payslipEnabled)
        <a href="{{ route('members.join.payslip') }}" @if ($current === 'payslip') aria-current="page" @endif>{{ __('members.verify.by_payslip') }}</a>
    @endif
</nav>
