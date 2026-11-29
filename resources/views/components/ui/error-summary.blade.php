{{--
    "There is a problem" box at the top of a failed form. Lists each error as a link
    to its field and takes focus when the page loads (unless :focus="false"). `errors`: field id => message,
    or a MessageBag or the view's $errors (the first message for each field).
--}}
@props(['errors', 'title' => null, 'focus' => true])
@php
    $list = [];
    if ($errors instanceof \Illuminate\Support\ViewErrorBag) {
        $errors = $errors->getBag('default');
    }
    if ($errors instanceof \Illuminate\Contracts\Support\MessageBag) {
        foreach ($errors->keys() as $key) {
            $list[$key] = $errors->first($key);
        }
    } else {
        $list = (array) $errors;
    }
@endphp
@if ($list !== [])
    <div {{ $attributes->class(['errsum', 'stack', 's-sm']) }} role="alert" aria-labelledby="error-summary-title" tabindex="-1" @if ($focus) autofocus @endif data-error-summary>
        <h2 class="h3" id="error-summary-title">{{ $title ?? __('core.ui.error_summary.title') }}</h2>
        <ul class="stack s-xs">
            @foreach ($list as $field => $message)
                <li><a href="#{{ $field }}">{{ $message }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
