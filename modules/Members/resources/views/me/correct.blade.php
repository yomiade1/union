@extends('layouts.app')

{{-- "Ask us to correct something" (S3.20): one text box; staff answer from Admin → Data requests and the reply shows on Your data. --}}
@section('title', __('members.privacy.correct'))
@section('help', \Modules\Members\Http\Controllers\PrivacyController::CORRECT_HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.privacy.correct')" :back="route('members.privacy')" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <form method="post" action="{{ route('members.privacy.correct.store') }}" class="stack s-lg" novalidate>
        @csrf
        <x-ui.field id="details" :label="__('members.privacy.correct_label')" :hint="__('members.privacy.correct_hint')" :error="$errors->first('details') ?: null">
            <x-ui.textarea rows="6" maxlength="{{ $max }}" required>{{ old('details') }}</x-ui.textarea>
        </x-ui.field>
        <x-ui.button type="submit">{{ __('members.privacy.correct_send') }}</x-ui.button>
    </form>
@endsection
