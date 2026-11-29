@extends('layouts.site')

{{-- After a union application. Shown for every post that passed the limiter, spam included. --}}
@section('title', __('orgs.apply.sent_title'))
@section('help', \Modules\Orgs\Http\Controllers\UnionApplicationController::HELP_KEY_SENT)

@section('content')
    <div class="measure stack s-md">
        <h1 class="h1" tabindex="-1">{{ __('orgs.apply.sent_title') }}</h1>
        <p class="lead">{{ __('orgs.apply.sent', ['days' => $days]) }}</p>
    </div>
@endsection
