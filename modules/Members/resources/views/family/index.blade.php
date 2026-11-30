@extends('layouts.app')

{{-- Family members (S3.18, MEM-05). No prototype screen: built from the prototype's list, form and sheet patterns
     ("Security and devices", "Invite a co-worker"). Removing works without JavaScript; with it, a sheet asks first. --}}
@section('title', __('members.family.title'))
@section('help', \Modules\Members\Http\Controllers\FamilyController::HELP_KEY)

@section('top-bar')
    <x-ui.top-bar :title="__('members.family.title')" :back="url('/app/me')" />
@endsection

@section('content')
    @if ($errors->any())
        <x-ui.error-summary :errors="$errors" />
    @endif
    <div class="stack s-sm">
        <h1 class="h1" tabindex="-1">{{ __('members.family.title') }}</h1>
        @if ($max > 0)
            <p class="lead">{{ __('members.family.body', ['max' => $max]) }}</p>
        @else
            <p class="lead">{{ __('members.family.off') }}</p>
        @endif
    </div>

    @if ($dependants->isNotEmpty())
        <section class="stack s-sm" aria-labelledby="family-list">
            <h2 class="h3" id="family-list">{{ __('members.family.list') }}</h2>
            <x-ui.list>
                @foreach ($dependants as $dependant)
                    <x-ui.list-item :title="$dependant->name" :meta="__('members.family.row_meta', [
                        'relation' => $dependant->relation->label(),
                        'status' => __('members.family.status.'.$dependant->status->value),
                    ])">
                        <x-slot:lead><x-ui.avatar :name="$dependant->name" /></x-slot:lead>
                        <x-slot:trail>
                            <form method="post" action="{{ route('members.family.remove', $dependant->ulid) }}" id="remove-form-{{ $dependant->ulid }}">
                                @csrf
                                <x-ui.button type="submit" variant="outline" size="sm" data-sheet-open="remove-{{ $dependant->ulid }}"
                                    :aria-label="__('members.family.remove_named', ['name' => $dependant->name])">{{ __('members.family.remove') }}</x-ui.button>
                            </form>
                        </x-slot:trail>
                    </x-ui.list-item>
                @endforeach
            </x-ui.list>
            @foreach ($dependants as $dependant)
                <x-ui.sheet id="remove-{{ $dependant->ulid }}" :title="__('members.family.remove_title', ['name' => $dependant->name])">
                    <div class="stack">
                        <p>{{ __('members.family.remove_body') }}</p>
                        <x-ui.button type="submit" variant="danger" form="remove-form-{{ $dependant->ulid }}">{{ __('members.family.remove_named', ['name' => $dependant->name]) }}</x-ui.button>
                        <x-ui.button type="button" variant="ghost" x-on:click="close">{{ __('members.family.keep') }}</x-ui.button>
                    </div>
                </x-ui.sheet>
            @endforeach
        </section>
    @endif

    <x-ui.card :title="__('members.family.what')">
        <p class="strong">{{ __('members.family.can_title') }}</p>
        <ul class="stack s-xs" role="list">
            <li class="row"><x-ui.icon name="check" size="sm" />{{ __('members.family.can.deals') }}</li>
            <li class="row"><x-ui.icon name="check" size="sm" />{{ __('members.family.can.prices') }}</li>
        </ul>
        <p class="strong">{{ __('members.family.cannot_title') }}</p>
        <ul class="stack s-xs" role="list">
            <li class="row"><x-ui.icon name="x" size="sm" />{{ __('members.family.cannot.card') }}</li>
            <li class="row"><x-ui.icon name="x" size="sm" />{{ __('members.family.cannot.wallet') }}</li>
            <li class="row"><x-ui.icon name="x" size="sm" />{{ __('members.family.cannot.messages') }}</li>
        </ul>
    </x-ui.card>

    @if ($max > 0 && ! $full)
        <form method="post" action="{{ route('members.family.store') }}" id="family" class="stack s-lg" tabindex="-1" novalidate>
            @csrf
            <h2 class="h3">{{ __('members.family.add_title') }}</h2>
            <x-ui.field id="name" :label="__('members.family.name')" :error="$errors->first('name') ?: null">
                <x-ui.input autocomplete="off" maxlength="80" :value="old('name')" required />
            </x-ui.field>
            <x-ui.field id="phone" :label="__('members.family.phone')" :hint="__('members.family.phone_hint')" :error="$errors->first('phone') ?: null">
                <x-ui.input type="tel" inputmode="tel" autocomplete="off" :prefix="$prefix" required />
            </x-ui.field>
            <x-ui.field id="relation" :label="__('members.family.relation')" :error="$errors->first('relation') ?: null">
                <x-ui.select :options="$relations" :selected="old('relation', 'spouse')" required />
            </x-ui.field>
            <x-ui.button type="submit">{{ __('members.family.add') }}</x-ui.button>
        </form>
    @elseif ($full)
        <x-ui.banner variant="info">{{ trans_choice('members.family.limit', $max, ['max' => $max]) }}</x-ui.banner>
    @endif

    <x-ui.trust-note icon="shield">{{ __('members.family.trust') }}</x-ui.trust-note>
@endsection
