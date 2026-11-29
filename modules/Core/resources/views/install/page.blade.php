@extends('layouts.flow')

@section('title', __('core.install.title'))
@section('help', \Modules\Core\Install\InstallWizard::HELP_KEY)

@section('content')
    <livewire:core.install-wizard />
@endsection
