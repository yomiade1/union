@extends('layouts.site')

@section('help', 'core.layout.site')

@section('content')
    <div class="stack s-sm measure">
        <h1 class="display" tabindex="-1">{{ brand('name') }}</h1>
        @if (filled(brand('tagline')))
            <p class="lead">{{ brand('tagline') }}</p>
        @endif
    </div>
@endsection
