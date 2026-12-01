@extends('layouts.flow')

{{-- Prototype "Your union is checking" (docs/design/passbook-prototype.html, SCREENS.pending). --}}
@section('title', __('members.pending.title'))
@section('help', \Modules\Members\Http\Controllers\Join\ResultController::PENDING_HELP_KEY)

@section('content')
    <div class="stack s-sm">
        <x-ui.tile icon="clock" variant="accent" size="lg" />
        <h1 class="h1" tabindex="-1">{{ __('members.pending.title') }}</h1>
        <p class="lead">{{ __('members.pending.body') }}</p>
    </div>
    <div class="card"><x-ui.steps :items="$steps" /></div>
    <x-ui.card :title="__('members.pending.while_title')" class="s-sm">
        <p class="muted">{{ __('members.pending.while') }}</p>
    </x-ui.card>
    <p class="small muted">{{ __('members.pending.wrong') }} <a href="{{ route('members.join.prove') }}">{{ __('members.pending.change') }}</a></p>
@endsection

@section('footer')
    <x-ui.button variant="outline" :href="route('members.deals')">{{ __('members.pending.deals') }}</x-ui.button>
@endsection
