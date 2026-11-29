@extends('layouts.flow')

{{-- Prototype "Welcome and language" (SCREENS.welcome). The language form is a plain GET: it works without JavaScript. --}}
@section('title', __('members.welcome.short_title'))
@section('help', \Modules\Members\Http\Controllers\WelcomeController::HELP_KEY)

@section('content')
    <div class="poster">
        <h1 class="display" tabindex="-1">{{ __('members.welcome.title') }}</h1>
        <p>{{ __('members.welcome.body') }}</p>
    </div>
    <ul class="facts">
        <li><x-ui.tile icon="phone" />{{ __('members.welcome.fact_bills') }}</li>
        <li><x-ui.tile icon="tag" />{{ __('members.welcome.fact_deals') }}</li>
        <li><x-ui.tile icon="users" />{{ __('members.welcome.fact_group') }}</li>
    </ul>
    <form method="get" action="{{ url('/locale') }}" class="stack s-sm" x-data="autoSubmit">
        <input type="hidden" name="back" value="/welcome">
        <x-ui.field id="code" :label="__('members.welcome.language')">
            <x-ui.select :options="$languages" :selected="$current" />
        </x-ui.field>
        <x-ui.button type="submit" variant="outline" size="sm">{{ __('members.welcome.change_language') }}</x-ui.button>
    </form>
@endsection

@section('footer')
    <x-ui.button :href="route('identity.sign_in')">{{ __('members.welcome.start') }}</x-ui.button>
    <x-ui.button :href="route('identity.sign_in')" variant="ghost">{{ __('members.welcome.have_account') }}</x-ui.button>
@endsection
