@extends('layouts.app')

{{-- Prototype "Deals": a placeholder until M5. --}}
@section('title', __('members.deals.title'))
@section('help', 'members.deals')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'deals']) @endsection

@section('content')
    <h1 class="h1" tabindex="-1">{{ __('members.deals.title') }}</h1>
    <x-ui.empty-state icon="tag">{{ __('members.deals.empty') }}</x-ui.empty-state>
@endsection
