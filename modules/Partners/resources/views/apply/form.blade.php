@extends('layouts.flow')

{{-- Public partner application (S4.05, PTR-01). No prototype screen: built like the union application. A plain form post: works without JavaScript. --}}
@section('title', __('partners.apply.title'))
@section('help', \Modules\Partners\Http\Controllers\Apply\ApplicationController::HELP_KEY)

@section('content')
    <form method="post" action="{{ route('partners.apply.store') }}" id="apply-form" class="stack s-lg" novalidate>
        @csrf
        @if ($errors->any())
            <x-ui.error-summary :errors="$errors" />
        @endif
        <div class="stack s-sm">
            <h1 class="h1" tabindex="-1">{{ __('partners.apply.title') }}</h1>
            <p class="lead">{{ __('partners.apply.body') }}</p>
        </div>

        {{-- People never see these. A filled website field or a very quick post means a bot. --}}
        <div hidden aria-hidden="true">
            <label for="website">{{ __('partners.apply.website') }}</label>
            <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="started" value="{{ $honeypot['started'] }}">

        <h2 class="h3">{{ __('partners.apply.about_business') }}</h2>
        <x-ui.field id="business_name" :label="__('partners.apply.business_name')">
            <x-ui.input :value="old('business_name')" autocomplete="organization" maxlength="150" required />
        </x-ui.field>
        <x-ui.field id="type" :label="__('partners.apply.type')">
            <x-ui.select :options="['' => __('partners.apply.choose')] + $types" :selected="old('type')" required />
        </x-ui.field>
        <x-ui.field id="category" :label="__('partners.apply.category')">
            <x-ui.select :options="['' => __('partners.apply.choose')] + $categories" :selected="old('category')" required />
        </x-ui.field>
        <x-ui.field id="state" :label="__('partners.apply.state')">
            <x-ui.select :options="['' => __('partners.apply.choose')] + $states" :selected="old('state')" required />
        </x-ui.field>
        <x-ui.field id="locations" :label="__('partners.apply.locations')">
            <x-ui.input type="number" inputmode="numeric" min="1" max="10000" :value="old('locations', '1')" required />
        </x-ui.field>

        <h2 class="h3">{{ __('partners.apply.about_you') }}</h2>
        <x-ui.field id="contact_name" :label="__('partners.apply.contact_name')">
            <x-ui.input :value="old('contact_name')" autocomplete="name" maxlength="120" required />
        </x-ui.field>
        <x-ui.field id="phone" :label="__('partners.apply.phone')" :hint="__('partners.apply.phone_hint')">
            <x-ui.input type="tel" inputmode="tel" autocomplete="tel-national" :value="old('phone')" required />
        </x-ui.field>
        <x-ui.field id="email" :label="__('partners.apply.email')" :hint="__('partners.apply.email_hint')">
            <x-ui.input type="email" :value="old('email')" autocomplete="email" maxlength="254" required />
        </x-ui.field>
        @if ($errors->first('email') === __('partners.apply.errors.email_taken'))
            <p><a class="link" href="{{ $signInUrl }}">{{ __('partners.apply.signin_link') }}</a></p>
        @endif
        <x-ui.field id="password" :label="__('partners.apply.password')" :hint="__('partners.apply.password_hint')">
            <x-ui.input type="password" autocomplete="new-password" required />
        </x-ui.field>
    </form>
    <p class="muted">{{ __('partners.apply.signin') }} <a class="link" href="{{ $signInUrl }}">{{ __('partners.apply.signin_link') }}</a></p>
@endsection

@section('footer')
    <x-ui.button type="submit" form="apply-form">{{ __('partners.apply.button') }}</x-ui.button>
@endsection
