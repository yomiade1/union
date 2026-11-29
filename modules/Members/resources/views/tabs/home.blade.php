@extends('layouts.app')

{{-- Prototype "Home" (SCREENS.home): a placeholder until M3. --}}
@section('title', __('members.tabs.home'))
@section('help', 'members.home')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'home']) @endsection

@section('content')
    <h1 class="h1" tabindex="-1">{{ $name !== null && $name !== '' ? __('members.home.hello', ['name' => $name]) : __('members.home.hello_anon') }}</h1>
    <x-ui.empty-state icon="wallet">{{ __('members.home.empty') }}</x-ui.empty-state>
@endsection
