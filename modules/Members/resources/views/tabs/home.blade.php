@extends('layouts.app')

{{-- Prototype "Home" (SCREENS.home): greeting, standing, the savings book (S3.17, MEM-06). "Pay less for",
     "Closing soon" and "Near you" arrive with M5 to M7. --}}
@section('title', __('members.tabs.home'))
@section('help', 'members.home')
@section('top-bar') @include('members::partials.top-bar') @endsection
@section('tab-bar') @include('members::partials.tab-bar', ['current' => 'home']) @endsection

@section('content')
    <div class="stack s-xs">
        <h1 class="h1" tabindex="-1">{{ $first !== null ? __('members.home.hello', ['name' => $first]) : __('members.home.hello_anon') }}</h1>
        @if ($place !== null)
            <p class="muted">{{ $place }}</p>
        @endif
    </div>
    @include('members::partials.standing-card')
    <section class="book" aria-labelledby="home-saved">
        @if ($standing === \Modules\Members\Enums\MemberStanding::Verified)
            <span class="stamp" aria-hidden="true"><x-ui.icon name="check" size="lg" /></span>
        @endif
        <p class="micro" id="home-saved">{{ __('members.home.saved_month') }}</p>
        <p class="display num"><span class="hl">{{ $summary->thisMonth->format() }}</span></p>
        <p class="small muted">{{ __('members.home.saved_total', ['amount' => $summary->sinceJoining->format()]) }}</p>
        <x-ui.bar-chart :items="$bars" :caption="__('members.home.chart_caption')"
            :label-head="__('members.home.chart_month')" :value-head="__('members.home.chart_saved')" />
        <div class="book-foot">
            <span class="small">{{ __('members.home.wallet', ['amount' => $wallet->format()]) }}</span>
            <a class="linkrow" href="{{ route('members.wallet') }}">{{ __('members.home.history') }}<x-ui.icon name="chev-r" size="sm" /></a>
        </div>
    </section>
    @if ($deals !== null)
        {{ $deals }}
    @endif
@endsection
