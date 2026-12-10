@extends('layouts.app')

{{-- The saved member card (S3.15 caches this page for use without data): the card body and when it was saved. --}}
@section('title', __('members.card.title'))
@section('help', \Modules\Members\Http\Controllers\CardController::HELP_KEY)
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'card']) @endsection

@section('content')
    <h1 class="h1" tabindex="-1">{{ __('members.card.title') }}</h1>
    @include('members::card.partials.body')
    @if ($codes !== null)
        {{ $codes }}
    @endif
    <p class="small muted">{{ __('members.card.saved_at', ['date' => $savedAt]) }}</p>
    @if ($card->hasEnd)
        <p class="small muted">{{ __('members.card.recheck', ['date' => $card->validUntil]) }}</p>
    @endif
@endsection
