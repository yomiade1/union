@extends('layouts.app')

{{-- Contact us (prototype SCREENS.contact entry point): the brand's contact details. The help centre and contact form replace it in M9. --}}
@section('title', __('members.contact.title'))
@section('help', \Modules\Members\Http\Controllers\ContactController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.contact.title')" :back="$back" />
@endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'me']) @endsection

@section('content')
    @if ($phone === null && $whatsapp === null && $email === null)
        <x-ui.empty-state icon="message">{{ __('members.contact.none') }}</x-ui.empty-state>
    @else
        <x-ui.list>
            @if ($phone !== null)
                <x-ui.list-item :title="__('members.contact.phone')" :meta="phone_display($phone)" :href="'tel:'.$phone">
                    <x-slot:lead><x-ui.tile icon="phone" /></x-slot:lead>
                </x-ui.list-item>
            @endif
            @if ($whatsapp !== null)
                <x-ui.list-item :title="__('members.contact.whatsapp')" :meta="phone_display($whatsappDisplay)" :href="$whatsapp" target="_blank" rel="noopener">
                    <x-slot:lead><x-ui.tile icon="message" /></x-slot:lead>
                </x-ui.list-item>
            @endif
            @if ($email !== null)
                <x-ui.list-item :title="__('members.contact.email')" :meta="$email" :href="'mailto:'.$email">
                    <x-slot:lead><x-ui.tile icon="message" /></x-slot:lead>
                </x-ui.list-item>
            @endif
        </x-ui.list>
    @endif
    <x-ui.trust-note>{{ __('identity.phone.never_ask') }}</x-ui.trust-note>
@endsection
