@extends('layouts.app')

{{-- Prototype "Security and devices" (docs/design/passbook-prototype.html, SCREENS.security). The prototype's App PIN switch is a link here: the PIN must be typed anyway, and a link works without JavaScript. --}}
@section('title', __('identity.devices.title'))
@section('help', \Modules\Identity\Http\Controllers\SecurityController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('identity.devices.title')" :back="url('/app/me')" />
@endsection

@section('content')
    @if ($pinEnabled)
        <x-ui.list>
            <x-ui.list-item :title="__('identity.pin.label')" :meta="__('identity.pin.hint')" :href="route('identity.pin.edit')">
                <x-slot:lead><x-ui.tile icon="lock" /></x-slot:lead>
                <x-slot:trail><span class="muted">{{ $pinOn ? __('identity.pin.on') : __('identity.pin.off') }}</span><x-ui.icon name="chev-r" /></x-slot:trail>
            </x-ui.list-item>
        </x-ui.list>
    @endif
    <section class="stack s-sm" aria-labelledby="devices-where">
        <h2 class="h3" id="devices-where">{{ __('identity.devices.where') }}</h2>
        <x-ui.list>
            <x-ui.list-item :title="$current->kind->currentLabel()" :meta="__('identity.devices.active_now', ['device' => $current->displayName()])">
                <x-slot:lead><x-ui.tile icon="phone" /></x-slot:lead>
                <x-slot:trail><x-ui.badge variant="success">{{ __('identity.devices.this') }}</x-ui.badge></x-slot:trail>
            </x-ui.list-item>
            @foreach ($others as $device)
                <x-ui.list-item :title="$device->displayName()" :meta="__('identity.devices.last_used', ['date' => $device->last_seen_at->copy()->setTimezone(\Modules\Identity\Notifications\NewDeviceNotice::TIMEZONE)->locale(app()->getLocale())->translatedFormat('j M Y')])">
                    <x-slot:lead><x-ui.tile icon="phone" /></x-slot:lead>
                    <x-slot:trail>
                        <form method="post" action="{{ route('identity.security.sign_out_device', $device) }}">
                            @csrf
                            <x-ui.button type="submit" variant="outline" size="sm" :aria-label="__('identity.devices.sign_out_named', ['device' => $device->displayName()])">{{ __('identity.devices.sign_out') }}</x-ui.button>
                        </form>
                    </x-slot:trail>
                </x-ui.list-item>
            @endforeach
        </x-ui.list>
    </section>
    @if ($others->isNotEmpty())
        <form method="post" action="{{ route('identity.security.sign_out_everywhere') }}">
            @csrf
            <x-ui.button type="submit" variant="outline">{{ __('identity.devices.sign_out_all') }}</x-ui.button>
        </form>
    @endif
    <x-ui.banner variant="info">{{ __('identity.devices.unknown') }}</x-ui.banner>
@endsection
