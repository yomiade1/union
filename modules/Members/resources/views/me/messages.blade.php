@extends('layouts.app')

{{-- Message choices from Me (S3.20): the joining step's "Choose what we send you" boxes, ticked as they stand. M8's preferences replace this page. --}}
@section('title', __('members.me.messages'))
@section('help', \Modules\Members\Http\Controllers\ConsentsController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.me.messages')" :back="url('/app/me')" />
@endsection

@section('content')
    <p class="lead">{{ __('members.consent.body') }}</p>
    <form method="post" action="{{ route('members.consents.store') }}" class="stack s-lg" novalidate>
        @csrf
        <fieldset class="card stack s-xs">
            <legend class="sr">{{ __('members.consent.legend') }}</legend>
            @foreach ($purposes as $purpose)
                <x-ui.checkbox :id="$purpose->value" :label="__('members.consent.'.$purpose->value)" :checked="$current[$purpose->value]"
                    :hint="__('members.consent.'.$purpose->value.'_sub', ['union' => $unionName])" />
            @endforeach
        </fieldset>
        <x-ui.banner variant="info">{{ __('members.consent.always') }}</x-ui.banner>
        <x-ui.button type="submit">{{ __('members.consents.save') }}</x-ui.button>
    </form>
@endsection
