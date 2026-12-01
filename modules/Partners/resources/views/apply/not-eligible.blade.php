@extends('layouts.flow')

{{-- A restricted category (S4.05, PARTNERS §5): nothing was stored. --}}
@section('title', __('partners.apply.not_eligible_title'))
@section('help', \Modules\Partners\Http\Controllers\Apply\ApplicationController::HELP_KEY_NOT_ELIGIBLE)

@section('content')
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.apply.not_eligible_title') }}</h1>
        <p class="lead">{{ __('partners.apply.not_eligible_body', ['category' => $category, 'brand' => brand('name')]) }}</p>
        @if ($supportEmail !== null)
            <p><a class="link" href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></p>
        @endif
    </div>
@endsection

@section('footer')
    <x-ui.button variant="outline" :href="route('partners.apply')">{{ __('partners.apply.back') }}</x-ui.button>
@endsection
