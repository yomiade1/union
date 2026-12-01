@extends('layouts.flow')

{{-- After "Join your team's account" (S4.07): the owners were asked; no account was made. --}}
@section('title', __('partners.duplicates.asked_title'))
@section('help', \Modules\Partners\Http\Controllers\Apply\DuplicateController::HELP_KEY)

@section('content')
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('partners.duplicates.asked_title') }}</h1>
        <p class="lead">{{ $name === null ? __('partners.duplicates.asked_body_unnamed') : __('partners.duplicates.asked_body', ['name' => $name]) }}</p>
    </div>
@endsection
