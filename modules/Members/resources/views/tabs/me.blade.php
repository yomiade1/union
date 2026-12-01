@extends('layouts.app')

{{-- Prototype "Me" (meBody): who you are, your account rows, Settings, appearance and Sign out (S3.17).
     The Help rows (help centre, messages) arrive with M8 and M9. --}}
@section('title', __('members.me.title'))
@section('help', 'members.me')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'me']) @endsection

@section('content')
    <h1 class="sr" tabindex="-1">{{ __('members.me.title') }}</h1>
    <div class="row">
        @if ($name !== null)
            <x-ui.avatar :name="$name" class="avatar-lg" />
        @else
            <x-ui.tile icon="user" size="lg" />
        @endif
        <div class="grow stack s-xs">
            <h2 class="h2">{{ $name ?? __('members.me.account') }}</h2>
            @if ($place !== null)
                <p class="small muted">{{ $place }}</p>
            @endif
            @if ($badge !== null)
                <p><x-ui.badge :variant="$badge['variant']" :icon="$badge['variant'] === 'success' ? 'check' : null">{{ $badge['text'] }}</x-ui.badge></p>
            @endif
        </div>
    </div>
    @if ($menu['account'] !== [])
        <x-ui.list>
            @foreach ($menu['account'] as $row)
                <x-ui.list-item :title="$row->title" :meta="$row->meta" :href="$row->href" data-me="{{ $row->key }}">
                    <x-slot:lead><x-ui.tile :icon="$row->icon" /></x-slot:lead>
                </x-ui.list-item>
            @endforeach
        </x-ui.list>
    @endif
    <section class="stack s-sm" aria-labelledby="me-settings">
        <h2 class="h3" id="me-settings">{{ __('members.me.settings') }}</h2>
        <x-ui.list>
            @foreach ($menu['settings'] as $row)
                <x-ui.list-item :title="$row->title" :meta="$row->meta" :href="$row->href" data-me="{{ $row->key }}">
                    <x-slot:lead><x-ui.tile :icon="$row->icon" /></x-slot:lead>
                </x-ui.list-item>
            @endforeach
        </x-ui.list>
    </section>
    <form method="post" action="{{ route('core.theme') }}" class="stack s-sm" x-data="autoSubmit">
        @csrf
        <input type="hidden" name="back" value="/app/me">
        <h2 class="h3" id="me-appearance">{{ __('members.me.appearance') }}</h2>
        <x-ui.segmented name="mode" :label="__('members.me.appearance')" :selected="$mode" :options="[
            'auto' => __('members.me.theme.auto'),
            'light' => __('members.me.theme.light'),
            'dark' => __('members.me.theme.dark'),
        ]" />
        <x-ui.button type="submit" variant="ghost" size="sm">{{ __('members.me.theme.save') }}</x-ui.button>
    </form>
    <form method="post" action="{{ route('identity.sign_out') }}">
        @csrf
        <x-ui.button type="submit" variant="outline"><x-ui.icon name="logout" size="sm" />{{ __('members.me.sign_out') }}</x-ui.button>
    </form>
@endsection
