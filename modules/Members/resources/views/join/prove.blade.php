@extends('layouts.flow')

{{-- Prototype "Prove membership" (docs/design/passbook-prototype.html, SCREENS.prove), staff number. A plain form post: works without JavaScript. --}}
@section('title', __('members.verify.title'))
@section('help', \Modules\Members\Http\Controllers\Join\ProveController::HELP_KEY)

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

    @include('members::join.partials.how-to-confirm', ['current' => 'staff_no', 'payslipEnabled' => $payslipEnabled])

    <form method="post" action="{{ route('members.join.prove.store') }}" id="proof" class="stack s-md" novalidate>
        @csrf
        <x-ui.field id="first_name" :error="$errors->first('first_name') ?: null" :label="__('members.verify.first_name')">
            <x-ui.input :value="old('first_name', $firstName)" maxlength="60" autocomplete="given-name" required />
        </x-ui.field>
        <x-ui.field id="surname" :error="$errors->first('surname') ?: null" :label="__('members.verify.surname')" :hint="__('members.verify.surname_hint')">
            <x-ui.input :value="old('surname', $surname)" maxlength="80" autocomplete="family-name" required />
        </x-ui.field>
        {{-- Never filled in: the staff number is not shown again, even after an error. --}}
        <x-ui.field id="staff_no" :error="$errors->first('staff_no') ?: null" :label="__('members.verify.staff_no')"
            :hint="$tryAgain || $errors->any() ? __('members.verify.staff_no_again') : __('members.verify.staff_no_hint')">
            <x-ui.input maxlength="40" autocomplete="off" inputmode="text" spellcheck="false" required />
        </x-ui.field>
    </form>

    <x-ui.trust-note>{{ __('members.verify.private') }}</x-ui.trust-note>
@endsection

@section('footer')
    <x-ui.button type="submit" form="proof">{{ __('members.verify.button') }}</x-ui.button>
@endsection
