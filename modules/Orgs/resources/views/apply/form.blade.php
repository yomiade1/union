@extends('layouts.site')

{{-- Public union application (ORG-02). A plain form post: works without JavaScript. --}}
@section('title', __('orgs.apply.title'))
@section('help', \Modules\Orgs\Http\Controllers\UnionApplicationController::HELP_KEY)

@section('content')
    <form method="post" action="{{ route('orgs.apply.store') }}" class="measure stack s-lg" novalidate>
        @csrf
        @if ($errors->any())
            <x-ui.error-summary :errors="$errors" />
        @endif
        <div class="stack s-sm">
            <h1 class="h1" tabindex="-1">{{ __('orgs.apply.title') }}</h1>
            <p class="lead">{{ __('orgs.apply.body', ['days' => $days]) }}</p>
        </div>

        {{-- People never see these. A filled website field or a very quick post means a bot. --}}
        <div hidden aria-hidden="true">
            <label for="website">{{ __('orgs.apply.website') }}</label>
            <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="started" value="{{ $honeypot['started'] }}">

        <h2 class="h3">{{ __('orgs.apply.about_union') }}</h2>
        <x-ui.field id="name" :label="__('orgs.apply.name')" :error="$errors->first('name') ?: null">
            <x-ui.input :value="old('name')" autocomplete="organization" maxlength="150" required />
        </x-ui.field>
        <x-ui.field id="short_name" :label="__('orgs.apply.short_name')" :hint="__('orgs.apply.short_name_hint')" :error="$errors->first('short_name') ?: null" optional>
            <x-ui.input :value="old('short_name')" maxlength="30" />
        </x-ui.field>
        <x-ui.field id="state" :label="__('orgs.apply.state')" :hint="__('orgs.apply.state_hint')" :error="$errors->first('state') ?: null">
            <x-ui.select :options="['' => __('orgs.apply.state_choose')] + $states" :selected="old('state')" required />
        </x-ui.field>
        <x-ui.field id="members_estimate" :label="__('orgs.apply.members_estimate')" :error="$errors->first('members_estimate') ?: null" optional>
            <x-ui.input type="number" inputmode="numeric" min="1" :value="old('members_estimate')" />
        </x-ui.field>

        <h2 class="h3">{{ __('orgs.apply.about_you') }}</h2>
        <x-ui.field id="contact_name" :label="__('orgs.apply.contact_name')" :error="$errors->first('contact_name') ?: null">
            <x-ui.input :value="old('contact_name')" autocomplete="name" maxlength="120" required />
        </x-ui.field>
        <x-ui.field id="contact_title" :label="__('orgs.apply.contact_title')" :hint="__('orgs.apply.contact_title_hint')" :error="$errors->first('contact_title') ?: null" optional>
            <x-ui.input :value="old('contact_title')" autocomplete="organization-title" maxlength="80" />
        </x-ui.field>
        <x-ui.field id="contact_email" :label="__('orgs.apply.contact_email')" :hint="__('orgs.apply.contact_email_hint')" :error="$errors->first('contact_email') ?: null">
            <x-ui.input type="email" :value="old('contact_email')" autocomplete="email" maxlength="254" required />
        </x-ui.field>
        <x-ui.field id="contact_phone" :label="__('orgs.apply.contact_phone')" :hint="__('identity.phone.hint')" :error="$errors->first('contact_phone') ?: null" optional>
            <x-ui.input type="tel" inputmode="tel" autocomplete="tel-national" :value="old('contact_phone')" />
        </x-ui.field>
        <x-ui.field id="message" :label="__('orgs.apply.message')" :hint="__('orgs.apply.message_hint', ['max' => number_format($messageMax)])" :error="$errors->first('message') ?: null" optional>
            <x-ui.textarea rows="4" maxlength="{{ $messageMax }}">{{ old('message') }}</x-ui.textarea>
        </x-ui.field>

        @php $canActError = $errors->first('can_act') ?: null; @endphp
        <div @class(['field', 'has-err' => $canActError !== null]) data-field="can_act">
            @if ($canActError !== null)
                <p class="err" id="can_act-e"><x-ui.icon name="alert" size="sm" />{{ $canActError }}</p>
            @endif
            <x-ui.checkbox id="can_act" :label="__('orgs.apply.can_act')" :checked="old('can_act') === '1'"
                :aria-describedby="$canActError !== null ? 'can_act-e' : null" :aria-invalid="$canActError !== null ? 'true' : null" />
        </div>

        <x-ui.button type="submit">{{ __('orgs.apply.button') }}</x-ui.button>
    </form>
@endsection
