@extends('layouts.app')

{{-- Prototype "Me" (meBody): the Settings list and Sign out. Profile, card and help rows arrive with M3, M8 and M9. --}}
@section('title', __('members.me.title'))
@section('help', 'members.me')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'me']) @endsection

@section('content')
    <h1 class="sr" tabindex="-1">{{ __('members.me.title') }}</h1>
    <section class="stack s-sm" aria-labelledby="me-settings">
        <h2 class="h3" id="me-settings">{{ __('members.me.settings') }}</h2>
        <x-ui.list>
            <x-ui.list-item :title="__('identity.devices.title')" :meta="trans_choice('identity.devices.count', $devices, ['count' => $devices])" :href="route('identity.security')">
                <x-slot:lead><x-ui.tile icon="lock" /></x-slot:lead>
            </x-ui.list-item>
            <x-ui.list-item :title="__('members.me.language')" :meta="$language" :href="route('members.welcome')">
                <x-slot:lead><x-ui.tile icon="globe" /></x-slot:lead>
            </x-ui.list-item>
        </x-ui.list>
    </section>
    <form method="post" action="{{ route('core.theme') }}" class="stack s-sm" x-data="autoSubmit">
        @csrf
        <input type="hidden" name="back" value="/app/me">
        <h2 class="h3" id="me-appearance">{{ __('members.me.appearance') }}</h2>
        <x-ui.segmented name="mode" :label="__('members.me.appearance')" :selected="$mode" :options="[
            'auto' => __('members.me.theme.auto'),
            'light' => __('members.me.theme.light'),
            'dark' => __('members.me.theme.dark'),
        ]" />
        <x-ui.button type="submit" variant="ghost" size="sm">{{ __('members.me.theme.save') }}</x-ui.button>
    </form>
    <form method="post" action="{{ route('identity.sign_out') }}">
        @csrf
        <x-ui.button type="submit" variant="outline"><x-ui.icon name="logout" size="sm" />{{ __('members.me.sign_out') }}</x-ui.button>
    </form>
@endsection
