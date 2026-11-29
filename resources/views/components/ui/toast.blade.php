{{-- A polite live region; messages show for 4 seconds. Never the only place an error appears. --}}
@props(['message' => null])
<div class="toasts" x-data="toast" data-message="{{ $message }}" role="status" aria-live="polite">
    <p class="toast" x-show="visible" x-text="message" @if ($message === null) hidden @endif>{{ $message }}</p>
</div>
