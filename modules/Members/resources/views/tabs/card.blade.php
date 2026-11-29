@extends('layouts.app')

{{-- Prototype "Card": a placeholder until M3. --}}
@section('title', __('members.card.title'))
@section('help', 'members.card')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'card']) @endsection

@section('content')
    <h1 class="h1" tabindex="-1">{{ __('members.card.title') }}</h1>
    <x-ui.empty-state icon="qr">{{ __('members.card.empty') }}</x-ui.empty-state>
@endsection
