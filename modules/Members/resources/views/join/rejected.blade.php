@extends('layouts.flow')

{{-- Prototype "Union could not confirm you" (docs/design/passbook-prototype.html, SCREENS.rejected). --}}
@section('title', __('members.rejected.title'))
@section('help', \Modules\Members\Http\Controllers\Join\ResultController::REJECTED_HELP_KEY)

@section('content')
    <div class="stack s-sm">
        <x-ui.tile icon="alert" variant="danger" size="lg" />
        <h1 class="h1" tabindex="-1">{{ __('members.rejected.title') }}</h1>
        <p class="lead">{{ __('members.rejected.body', ['reason' => $reason]) }}</p>
        @if ($note !== null && $note !== '')
            <p>{{ __('members.rejected.note', ['note' => $note]) }}</p>
        @endif
    </div>
    <x-ui.card :title="__('members.rejected.what')" class="s-sm">
        <ul class="stack s-sm">
            <li>{{ __('members.rejected.try_again') }}</li>
            @if ($payslipEnabled)
                <li>{{ __('members.rejected.send_photo') }}</li>
            @endif
            <li>{{ __('members.rejected.ask_branch') }}</li>
        </ul>
    </x-ui.card>
    <x-ui.trust-note icon="shield">{{ __('members.rejected.not_charged') }}</x-ui.trust-note>
@endsection

@section('footer')
    <x-ui.button :href="route('members.join.prove')">{{ __('members.rejected.retry') }}</x-ui.button>
    <x-ui.button variant="outline" :href="route('members.contact')">{{ __('members.rejected.contact') }}</x-ui.button>
@endsection
