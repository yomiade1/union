<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('identity.invitation.title') }} · {{ brand('name') }}</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css'])
        @endif
    </head>
    <body data-help="identity.invitation.accept">
        <x-announcement />
        <main>
            <h1>{{ __('identity.invitation.heading', ['brand' => brand('name')]) }}</h1>
            <p>{{ __('identity.invitation.intro', ['name' => $user->name]) }}</p>

            @if ($errors->any())
                <div role="alert" aria-labelledby="error-summary-title">
                    <h2 id="error-summary-title">{{ __('identity.invitation.error_summary') }}</h2>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li><a href="#password">{{ $error }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="post" action="{{ $action }}">
                @csrf
                <p>
                    <label for="email">{{ __('identity.invitation.email') }}</label>
                    <input id="email" type="email" value="{{ $user->email }}" readonly autocomplete="username">
                </p>
                <p>
                    <label for="password">{{ __('identity.invitation.password') }}</label>
                    <span id="password-hint">{{ __('identity.invitation.password_hint') }}</span>
                    <input id="password" name="password" type="password" required autocomplete="new-password" aria-describedby="password-hint">
                </p>
                <p>
                    <label for="password_confirmation">{{ __('identity.invitation.password_confirmation') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
                </p>
                <button type="submit">{{ __('identity.invitation.submit') }}</button>
            </form>
        </main>
    </body>
</html>
