{{--
    Document task (S4.12, ADR-033, ADR-041): what is on file, a signed download
    link, and a native multipart form posted to partners.documents.store. No
    Livewire or JavaScript is involved.
--}}
@php($problems = $document['problems'])
@if ($problems->isNotEmpty())
    <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="document-errors-title" tabindex="-1" autofocus data-error-summary>
        <h2 id="document-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
        <ul class="mt-2 list-disc ps-5">
            @foreach ($problems->keys() as $field)
                <li><a class="font-medium text-danger-700 underline dark:text-danger-400" href="#{{ $field }}">{{ $problems->first($field) }}</a></li>
            @endforeach
        </ul>
    </div>
@endif

@if ($document['downloadUrl'] !== null)
    <x-filament::section>
        <div class="grid gap-1">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.documents.on_file') }}</h2>
            <p class="text-gray-700 dark:text-gray-200">{{ __('partners.documents.uploaded_on', ['date' => $document['uploadedOn']]) }}</p>
            @if ($document['expiresOn'] !== null)
                <p class="text-gray-700 dark:text-gray-200">{{ __('partners.documents.expires', ['date' => $document['expiresOn']]) }}</p>
            @endif
            <p><a class="pc-link" href="{{ $document['downloadUrl'] }}" download>{{ __('partners.documents.download') }}<span class="sr-only"> {{ $this->getTitle() }}</span></a></p>
        </div>
    </x-filament::section>
@endif

@if ($document['open'])
    <form method="post" action="{{ $document['action'] }}" enctype="multipart/form-data" class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
        @csrf
        <div class="grid gap-6">
            <div class="grid gap-2">
                <label for="file" class="text-sm font-medium text-gray-950 dark:text-white">{{ $document['downloadUrl'] !== null ? __('partners.documents.replace') : __('partners.documents.file') }}</label>
                <p id="file-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ $document['hint'] }}</p>
                @if ($problems->has('file'))
                    <p id="file-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('file') }}</p>
                @endif
                <input
                    id="file"
                    name="file"
                    type="file"
                    accept="{{ $document['accept'] }}"
                    required
                    aria-describedby="file-hint{{ $problems->has('file') ? ' file-error' : '' }}"
                    @if ($problems->has('file')) aria-invalid="true" @endif
                    class="block min-h-11 w-full rounded-lg text-sm text-gray-950 ring-1 ring-gray-950/10 file:me-4 file:min-h-11 file:rounded-s-lg file:border-0 file:bg-gray-100 file:px-4 file:font-medium file:text-gray-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-white dark:ring-white/20 dark:file:bg-white/10 dark:file:text-white"
                >
            </div>

            @if ($document['expires'])
                <div class="grid gap-2">
                    <label for="expires_on" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('partners.documents.expires_on') }}</label>
                    <p id="expires_on-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('partners.documents.expires_hint') }}</p>
                    @if ($problems->has('expires_on'))
                        <p id="expires_on-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $problems->first('expires_on') }}</p>
                    @endif
                    <input
                        id="expires_on"
                        name="expires_on"
                        type="date"
                        min="{{ $document['min'] }}"
                        value="{{ $document['old'] }}"
                        required
                        aria-describedby="expires_on-hint{{ $problems->has('expires_on') ? ' expires_on-error' : '' }}"
                        @if ($problems->has('expires_on')) aria-invalid="true" @endif
                        class="block min-h-11 w-full max-w-xs rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                    >
                </div>
            @endif

            <div>
                <button type="submit" class="fi-btn fi-color-primary fi-btn-color-primary fi-size-md fi-btn-size-md inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50 dark:bg-primary-500 dark:hover:bg-primary-400">
                    {{ __('partners.documents.upload') }}
                </button>
            </div>
        </div>
    </form>
@endif
