@extends('layouts.app')

{{-- Prototype "Wallet": a placeholder until M6. --}}
@section('title', __('members.wallet.title'))
@section('help', 'members.wallet')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'wallet']) @endsection

@section('content')
    <h1 class="h1" tabindex="-1">{{ __('members.wallet.title') }}</h1>
    <x-ui.empty-state icon="wallet">{{ __('members.wallet.empty') }}</x-ui.empty-state>
@endsection
