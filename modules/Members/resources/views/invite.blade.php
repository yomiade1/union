@extends('layouts.app')

{{-- Prototype "Invite a co-worker" (SCREENS.invite), S3.19. Rewards are recorded as pending; M6 pays them into wallets. --}}
@section('title', __('members.invite.screen'))
@section('help', \Modules\Members\Http\Controllers\ReferralController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.invite.screen')" :back="url('/app/me')" />
@endsection

@section('content')
    <div class="stack s-sm">
        <x-ui.tile icon="gift" variant="accent" size="lg" />
        <h2 class="h1">{{ __('members.invite.title', ['amount' => $amount]) }}</h2>
        <p class="lead">{{ __('members.invite.body', ['amount' => $amount]) }}</p>
    </div>
    <div class="card stack s-md">
        <p class="small muted">{{ __('members.invite.your_link') }}</p>
        <x-ui.copy-row :value="$link" :label="__('members.invite.link_label')" />
        <a class="btn btn-primary" href="{{ $whatsapp }}" rel="noopener noreferrer" target="_blank"><x-ui.icon name="share" size="sm" />{{ __('members.invite.share') }}</a>
    </div>
    <div class="card">
        <x-ui.key-value :items="[
            __('members.invite.joined') => $joined,
            __('members.invite.confirmed') => $confirmed,
            __('members.invite.waiting') => $waiting,
        ]" />
    </div>
    <p class="small muted">{{ __('members.invite.rules') }}</p>
@endsection
