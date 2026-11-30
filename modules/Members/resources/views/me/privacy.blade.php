@extends('layouts.app')

{{-- Prototype "Your data" (SCREENS.privacy), S3.20. Download is a form post; the file is linked here once it is ready. --}}
@section('title', __('members.privacy.title'))
@section('help', \Modules\Members\Http\Controllers\PrivacyController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.privacy.title')" :back="url('/app/me')" />
@endsection

@section('content')
    <x-ui.list>
        <li>
            <form method="post" action="{{ route('members.privacy.export') }}">
                @csrf
                <button type="submit" class="li">
                    <x-ui.tile icon="download" />
                    <span class="li-b">
                        <span class="li-t">{{ __('members.privacy.download') }}</span>
                        <span class="li-m">{{ $making ? __('members.privacy.requested') : __('members.privacy.download_meta') }}</span>
                    </span>
                </button>
            </form>
        </li>
        @if ($ready !== null)
            <x-ui.list-item :title="__('members.privacy.ready', ['date' => $readyUntil])" :meta="__('members.privacy.ready_meta')"
                :href="route('members.privacy.download', $ready->ulid)" data-privacy="ready">
                <x-slot:lead><x-ui.tile icon="file" variant="accent" /></x-slot:lead>
            </x-ui.list-item>
        @endif
        <x-ui.list-item :title="__('members.privacy.who')" :meta="__('members.privacy.who_meta')" :href="route('members.privacy.who')">
            <x-slot:lead><x-ui.tile icon="eye" /></x-slot:lead>
        </x-ui.list-item>
        <x-ui.list-item :title="__('members.privacy.correct')" :meta="__('members.privacy.correct_meta')" :href="route('members.privacy.correct')">
            <x-slot:lead><x-ui.tile icon="file" /></x-slot:lead>
        </x-ui.list-item>
    </x-ui.list>

    @if ($corrections->isNotEmpty())
        <section class="stack s-sm" aria-labelledby="privacy-requests">
            <h2 class="h3" id="privacy-requests">{{ __('members.privacy.requests') }}</h2>
            <x-ui.list>
                @foreach ($corrections as $correction)
                    <x-ui.list-item :title="__('members.privacy.request_meta', [
                        'status' => $correction->status->label(),
                        'date' => \Modules\Members\Data\CardView::date($correction->created_at ?? now()),
                    ])" :meta="$correction->note !== null ? __('members.privacy.reply', ['note' => $correction->note]) : null" />
                @endforeach
            </x-ui.list>
        </section>
    @endif

    <div class="card stack s-sm">
        <h2 class="h3">{{ __('members.privacy.delete_title') }}</h2>
        <p class="muted">{{ __('members.privacy.delete_body') }}</p>
        <x-ui.button variant="outline" :href="url('/app/me/data/delete')">{{ __('members.privacy.delete') }}</x-ui.button>
    </div>
    <p class="small muted">{{ __('members.privacy.questions') }} <a class="link" href="{{ route('members.contact') }}">{{ __('members.privacy.contact') }}</a>.</p>
@endsection
