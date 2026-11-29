@extends('layouts.flow')

{{-- Served by the service worker for a page that cannot load without a connection. --}}
@section('title', __('core.offline.title'))
@section('help', 'core.offline')

@section('content')
    <div class="stack s-md">
        <x-ui.tile icon="wifi-off" size="lg" />
        <h1 class="h1" tabindex="-1">{{ __('core.offline.title') }}</h1>
        <p class="lead">{{ __('core.offline.body') }}</p>
    </div>
@endsection
