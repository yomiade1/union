@extends('layouts.flow')

{{-- Prototype "Prove membership" (SCREENS.prove), payslip photo. A plain multipart form post: works without JavaScript. --}}
@section('title', __('members.verify.title'))
@section('help', \Modules\Members\Http\Controllers\Join\ProveController::PAYSLIP_HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="route('members.join.union')" :label="__('core.ui.top_bar.back')" />
    <x-ui.stepper :current="3" :total="3" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('members.verify.title') }}</h1>
        <p class="lead">{{ __('members.verify.body', ['union' => $union->name]) }}</p>
    </div>

    @include('members::join.partials.how-to-confirm', ['current' => 'payslip', 'payslipEnabled' => $payslipEnabled])

    <form method="post" action="{{ route('members.join.payslip.store') }}" id="proof" enctype="multipart/form-data" class="stack s-md" novalidate>
        @csrf
        <x-ui.field id="first_name" :error="$errors->first('first_name') ?: null" :label="__('members.verify.first_name')">
            <x-ui.input :value="old('first_name', $firstName)" maxlength="60" autocomplete="given-name" required />
        </x-ui.field>
        <x-ui.field id="surname" :error="$errors->first('surname') ?: null" :label="__('members.verify.surname')" :hint="__('members.verify.surname_hint')">
            <x-ui.input :value="old('surname', $surname)" maxlength="80" autocomplete="family-name" required />
        </x-ui.field>

        @php $payslipError = $errors->first('payslip') ?: null; @endphp
        <x-ui.field id="payslip" :label="__('members.verify.payslip')" :hint="__('members.verify.payslip_hint')" :error="$payslipError">
            <div class="filepick" x-data="filePicked">
                <label class="btn btn-outline" for="payslip"><x-ui.icon name="camera" size="sm" />{{ __('members.verify.payslip_choose') }}</label>
                <input class="sr" id="payslip" name="payslip" type="file" accept="image/jpeg,image/png,image/webp" capture="environment"
                    aria-describedby="payslip-h{{ $payslipError !== null ? ' payslip-e' : '' }}" @if ($payslipError !== null) aria-invalid="true" @endif required>
                <p class="small muted" data-file-name data-chosen="{{ __('members.verify.payslip_chosen') }}" aria-live="polite" hidden></p>
            </div>
        </x-ui.field>

        @php $consentError = $errors->first('consent') ?: null; @endphp
        <div class="stack s-xs" data-field="consent">
            @if ($consentError !== null)
                <p class="err" id="consent-e"><x-ui.icon name="alert" size="sm" />{{ $consentError }}</p>
            @endif
            <x-ui.checkbox id="consent" :label="__('members.verify.payslip_consent')" :hint="__('members.verify.payslip_kept', ['days' => $keepDays])"
                :checked="old('consent') === '1'" required
                :aria-describedby="$consentError !== null ? 'consent-e' : null" :aria-invalid="$consentError !== null ? 'true' : null" />
        </div>

        <p class="small muted">{{ __('members.verify.payslip_time') }}</p>
    </form>

    <x-ui.trust-note>{{ __('members.verify.private') }}</x-ui.trust-note>
@endsection

@section('footer')
    <x-ui.button type="submit" form="proof">{{ __('members.verify.button') }}</x-ui.button>
@endsection
