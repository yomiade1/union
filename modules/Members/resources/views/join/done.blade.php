@extends('layouts.flow')

{{-- Prototype "You're in" (docs/design/passbook-prototype.html, SCREENS.verified). --}}
@section('title', __('members.verified.short_title'))
@section('help', \Modules\Members\Http\Controllers\Join\ResultController::DONE_HELP_KEY)

@section('content')
    <div class="stack s-sm">
        <x-ui.tile icon="check" variant="success" size="lg" />
        <h1 class="h1" tabindex="-1">{{ $firstName !== null ? __('members.verified.title', ['name' => $firstName]) : __('members.verified.title_anon') }}</h1>
        <p class="lead">{{ __('members.verified.body', ['union' => (string) $member->union?->name]) }}</p>
    </div>
    <x-members::member-card :card="$card" :qr="$qr" size="mini" />
    <p class="trust"><x-ui.icon name="wifi-off" size="sm" /><span>{{ __('members.verified.offline') }}</span></p>
@endsection

@section('footer')
    <x-ui.button :href="route('members.home')">{{ __('members.verified.button') }}</x-ui.button>
@endsection
