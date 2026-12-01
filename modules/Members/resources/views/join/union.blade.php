@extends('layouts.flow')

{{-- Prototype "Find your union" (docs/design/passbook-prototype.html, SCREENS.union). Plain form posts: works without JavaScript. --}}
@section('title', __('members.union.title'))
@section('help', \Modules\Members\Http\Controllers\Join\UnionController::HELP_KEY)

@section('flow-head')
    <x-ui.icon-button icon="chev-l" :href="route('members.home')" :label="__('core.ui.top_bar.back')" />
    <x-ui.stepper :current="2" :total="3" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <h1 class="h1" tabindex="-1">{{ __('members.union.title') }}</h1>

    @if ($union !== null)
        <fieldset class="opts">
            <legend class="sr">{{ __('members.union.chosen') }}</legend>
            <x-ui.option name="chosen_union" :value="$union->ulid" :title="$union->name" :meta="$unionLabel" checked disabled>
                <x-slot:lead><x-ui.tile icon="building" /></x-slot:lead>
            </x-ui.option>
        </fieldset>
        <p><a class="linkrow" href="{{ route('members.join.union', ['change' => 1]) }}">{{ __('members.union.change') }}</a></p>

        <form method="post" action="{{ route('members.join.branch') }}" id="branch-form" class="stack s-lg" novalidate>
            @csrf
            @if ($branches->isNotEmpty())
                <x-ui.field id="branch" :label="__('members.union.branch')" :error="$errors->first('branch') ?: null">
                    <x-ui.select :options="['' => __('members.union.branch_choose')] + $branches->pluck('name', 'ulid')->all()"
                        :selected="old('branch', $branches->firstWhere('id', $branch)?->ulid)" required />
                </x-ui.field>
            @endif
        </form>
    @else
        <form method="get" action="{{ route('members.join.union') }}" class="stack s-sm" role="search">
            <x-ui.search id="q" :label="__('members.union.search')" :value="$query" :visible-label="true" maxlength="150" />
            <x-ui.button type="submit" variant="outline" size="sm">{{ __('members.union.find') }}</x-ui.button>
        </form>

        @if ($results->isNotEmpty())
            <form method="post" action="{{ route('members.join.union.choose') }}" id="union-form" novalidate>
                @csrf
                <input type="hidden" name="q" value="{{ $query }}">
                @php $unionError = $errors->first('union') ?: null; @endphp
                <fieldset class="opts" @if ($unionError !== null) aria-describedby="union-e" @endif>
                    <legend class="sr">{{ __('members.union.results') }}</legend>
                    @if ($unionError !== null)
                        <p class="err" id="union-e"><x-ui.icon name="alert" size="sm" />{{ $unionError }}</p>
                    @endif
                    @foreach ($results as $result)
                        <x-ui.option name="union" :value="$result->ulid" :title="$result->name" :meta="$labels[$result->id]"
                            :id="$loop->first ? 'union' : null" :checked="$results->count() === 1">
                            <x-slot:lead><x-ui.tile icon="building" /></x-slot:lead>
                        </x-ui.option>
                    @endforeach
                </fieldset>
            </form>
        @elseif ($query !== '')
            <x-ui.empty-state icon="search">{{ __('members.union.none', ['query' => $query]) }}</x-ui.empty-state>
        @elseif ($errors->has('union'))
            <p class="err" id="union"><x-ui.icon name="alert" size="sm" />{{ $errors->first('union') }}</p>
        @endif

        <section class="stack s-sm" aria-labelledby="missing-title">
            <div>
                <h2 class="h3" id="missing-title">{{ __('members.union.missing') }}</h2>
                <p class="small muted">{{ __('members.union.missing_body') }}</p>
            </div>
            <form method="post" action="{{ route('members.join.union_missing') }}" class="stack s-md" novalidate>
                @csrf
                <x-ui.field id="missing_name" :label="__('members.union.missing_name')" :error="$errors->first('missing_name') ?: null">
                    <x-ui.input :value="old('missing_name')" maxlength="{{ $missingMax }}" autocomplete="off" required />
                </x-ui.field>
                <x-ui.field id="missing_state" :label="__('members.union.missing_state')" :error="$errors->first('missing_state') ?: null" optional>
                    <x-ui.select :options="['' => __('members.union.missing_state_choose')] + $states" :selected="old('missing_state')" />
                </x-ui.field>
                <x-ui.button type="submit" variant="outline" size="sm">{{ __('members.union.missing_send') }}</x-ui.button>
            </form>
        </section>
    @endif
@endsection

@if ($union !== null)
    @section('footer')
        <x-ui.button type="submit" form="branch-form">{{ __('members.union.continue') }}</x-ui.button>
    @endsection
@elseif ($results->isNotEmpty())
    @section('footer')
        <x-ui.button type="submit" form="union-form">{{ __('members.union.choose') }}</x-ui.button>
    @endsection
@endif
