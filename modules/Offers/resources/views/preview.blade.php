@extends('layouts.app')

{{-- The member preview of a deal in the builder (S5.13, PTR-05): the same components as the member app, no tab bar. --}}
@section('title', __('offers.preview.title'))
@section('help', \Modules\Offers\Http\Controllers\Partner\PreviewController::HELP_KEY)

@section('content')
    <x-ui.banner variant="info">{{ __('offers.preview.banner') }}</x-ui.banner>
    <div data-preview>
        @if ($view === 'row')
            <ul class="list"><x-offers::deal-row :deal="$deal" /></ul>
        @else
            <div class="stack s-lg"><x-offers::deal-ticket :deal="$deal" /><x-offers::deal-details :deal="$deal" /><x-offers::deal-where :deal="$deal" /></div>
        @endif
    </div>
@endsection
