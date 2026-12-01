@extends('layouts.app')

{{-- Prototype "Card (centre tab)" (SCREENS.card, cardBody, memberCard); empty states by standing. --}}
@section('title', __('members.card.title'))
@section('help', \Modules\Members\Http\Controllers\CardController::HELP_KEY)
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'card']) @endsection
{{-- S3.15 (ADR-034): app.js asks for the saved card so the service worker keeps it. --}}
@if ($card !== null)
    @push('head')
        <meta name="offline-card" content="{{ route('members.card.offline', absolute: false) }}">
    @endpush
@endif

@section('content')
    <h1 class="h1" tabindex="-1">{{ __('members.card.title') }}</h1>
    @if ($card !== null)
        @if ($rechecking)
            <x-ui.banner variant="info">{{ __('members.card.rechecking') }}</x-ui.banner>
        @endif
        @include('members::card.partials.body')
        <section class="stack s-sm" aria-labelledby="card-ready">
            <h2 class="h2" id="card-ready">{{ __('members.card.ready') }}</h2>
            <p class="small muted">{{ __('members.card.ready_body') }}</p>
            <x-ui.empty-state icon="bookmark">{{ __('members.card.ready_empty') }}</x-ui.empty-state>
        </section>
        @if ($card->hasEnd)
            <p class="small muted">{{ __('members.card.recheck', ['date' => $card->validUntil]) }}</p>
        @endif
    @else
        <x-ui.empty-state icon="idcard">
            {{ $empty['text'] }}
            <x-slot:action><a class="linkrow" href="{{ $empty['href'] }}">{{ $empty['link'] }}</a></x-slot:action>
        </x-ui.empty-state>
    @endif
@endsection
