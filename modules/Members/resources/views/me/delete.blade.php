@extends('layouts.flow')

{{-- "Delete your account?" (S3.21, prototype SHEETS.delete): the page form of the sheet on Your data, for when JavaScript is off. Both post to the same route. --}}
@section('title', __('members.delete.title'))
@section('help', \Modules\Members\Http\Controllers\PrivacyController::DELETE_HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="route('members.privacy')" :label="__('core.ui.top_bar.back')" />
@endsection

@section('content')
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('members.delete.title') }}</h1>
        <p class="lead">{{ __('members.delete.body') }}</p>
        @if ($hasFamily)
            <p>{{ __('members.delete.family') }}</p>
        @endif
    </div>
    <form method="post" action="{{ route('members.privacy.delete.store') }}" id="delete-form">
        @csrf
    </form>
@endsection

@section('footer')
    <div class="stack s-sm">
        <x-ui.button type="submit" variant="danger" form="delete-form">{{ __('members.delete.confirm') }}</x-ui.button>
        <x-ui.button variant="outline" :href="route('members.privacy')">{{ __('members.delete.keep') }}</x-ui.button>
    </div>
@endsection
