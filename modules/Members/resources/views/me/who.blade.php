@extends('layouts.app')

{{-- "Who can see my data" (S3.20): plain words from lang keys; periods read from settings where they are settings (SECURITY §6). --}}
@section('title', __('members.privacy.who'))
@section('help', \Modules\Members\Http\Controllers\PrivacyController::WHO_HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.privacy.who')" :back="route('members.privacy')" />
@endsection

@section('content')
    <section class="card stack s-sm" aria-labelledby="who-hold">
        <h2 class="h3" id="who-hold">{{ __('members.privacy.who_page.hold_title') }}</h2>
        <ul class="stack s-xs" role="list">
            <li>{{ __('members.privacy.who_page.hold.phone') }}</li>
            <li>{{ __('members.privacy.who_page.hold.union') }}</li>
            <li>{{ __('members.privacy.who_page.hold.staff_no') }}</li>
            <li>{{ __('members.privacy.who_page.hold.payslip', ['days' => $payslipDays]) }}</li>
            <li>{{ __('members.privacy.who_page.hold.choices') }}</li>
        </ul>
    </section>
    <section class="card stack s-sm" aria-labelledby="who-see">
        <h2 class="h3" id="who-see">{{ __('members.privacy.who_page.see_title') }}</h2>
        <ul class="stack s-xs" role="list">
            <li>{{ __('members.privacy.who_page.see.you') }}</li>
            <li>{{ __('members.privacy.who_page.see.union') }}</li>
            <li>{{ __('members.privacy.who_page.see.staff') }}</li>
            <li>{{ __('members.privacy.who_page.see.shops') }}</li>
        </ul>
    </section>
    <section class="card stack s-sm" aria-labelledby="who-keep">
        <h2 class="h3" id="who-keep">{{ __('members.privacy.who_page.keep_title') }}</h2>
        <ul class="stack s-xs" role="list">
            <li>{{ __('members.privacy.who_page.keep.payslip', ['days' => $payslipDays]) }}</li>
            <li>{{ __('members.privacy.who_page.keep.codes') }}</li>
            <li>{{ __('members.privacy.who_page.keep.file', ['days' => $fileDays]) }}</li>
            <li>{{ __('members.privacy.who_page.keep.deleted') }}</li>
            <li>{{ __('members.privacy.who_page.keep.payments') }}</li>
            <li>{{ __('members.privacy.who_page.keep.requests', ['days' => $requestDays]) }}</li>
        </ul>
    </section>
@endsection
