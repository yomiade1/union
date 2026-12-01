{{--
    Member list upload (UNI-03, ADR-033): a native multipart form to the
    members.lists.upload route. No Livewire or JavaScript is involved.
--}}
<x-filament-panels::page>
    @if ($uploadErrors->isNotEmpty())
        <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="upload-errors-title" tabindex="-1" autofocus data-error-summary>
            <h2 id="upload-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
            <ul class="mt-2 list-disc ps-5">
                @foreach ($uploadErrors->keys() as $field)
                    <li><a class="font-medium text-danger-700 underline dark:text-danger-400" href="#{{ $field }}">{{ $uploadErrors->first($field) }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ $action }}" enctype="multipart/form-data" class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
        @csrf
        <div class="grid gap-6">
            <div class="grid gap-2">
                <label for="file" class="text-sm font-medium text-gray-950 dark:text-white">{{ __('members.lists.file_label') }}</label>
                <p id="file-hint" class="text-sm text-gray-600 dark:text-gray-300">{{ __('members.lists.upload_hint', ['mb' => $maxMb]) }}</p>
                @if ($uploadErrors->has('file'))
                    <p id="file-error" class="text-sm font-medium text-danger-700 dark:text-danger-400">{{ $uploadErrors->first('file') }}</p>
                @endif
                <input
                    id="file"
                    name="file"
                    type="file"
                    accept=".csv,text/csv,.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    required
                    aria-describedby="file-hint{{ $uploadErrors->has('file') ? ' file-error' : '' }}"
                    @if ($uploadErrors->has('file')) aria-invalid="true" @endif
                    class="block min-h-11 w-full rounded-lg text-sm text-gray-950 ring-1 ring-gray-950/10 file:me-4 file:min-h-11 file:rounded-s-lg file:border-0 file:bg-gray-100 file:px-4 file:font-medium file:text-gray-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-white dark:ring-white/20 dark:file:bg-white/10 dark:file:text-white"
                >
            </div>

            <div class="flex min-h-11 items-center gap-3">
                <input id="has_header" name="has_header" type="checkbox" value="1" @checked($hasHeader)
                    class="size-5 rounded border-gray-300 text-primary-600 focus-visible:ring-2 focus-visible:ring-primary-600 dark:border-white/20 dark:bg-white/5">
                <label for="has_header" class="text-sm text-gray-950 dark:text-white">{{ __('members.lists.has_header') }}</label>
            </div>

            <div>
                <button type="submit" class="fi-btn fi-color-primary fi-btn-color-primary fi-size-md fi-btn-size-md inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50 dark:bg-primary-500 dark:hover:bg-primary-400">
                    {{ __('members.lists.upload_button') }}
                </button>
            </div>
        </div>
    </form>
</x-filament-panels::page>
