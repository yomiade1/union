{{--
    The deal builder (S5.12, PARTNERS §5 Stage 3): the form on the left, saved
    field by field; guardrails, the saving and the preview on the right.
--}}
<x-filament-panels::page>
    <p class="sr-only" role="status" aria-live="polite">{{ $announcement }}</p>
    @if ($note !== null)
        <div role="status">
            <x-filament::callout :color="$rejected ? 'danger' : 'warning'" :heading="__($rejected ? 'offers.builder.rejected' : 'offers.builder.returned')" :description="__('offers.builder.review_note', ['note' => $note])" />
        </div>
    @endif
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="grid gap-6 lg:col-span-2">
            {{ $this->form }}
            <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-labelledby="estimate-title">
                <h2 id="estimate-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('offers.builder.estimate_title') }}</h2>
                <label class="mt-3 grid gap-1 text-sm" for="estimate-members">
                    <span class="font-medium text-gray-950 dark:text-white">{{ __('offers.builder.fields.estimate_members') }}</span>
                    <input id="estimate-members" type="number" min="1" max="100000" inputmode="numeric" wire:model.blur="estimateMembers"
                        class="min-h-11 rounded-lg border-gray-300 dark:border-white/20 dark:bg-white/5">
                </label>
                <p class="mt-3 text-gray-700 dark:text-gray-200">{{ $estimate }}</p>
            </section>
        </div>
        <aside class="grid content-start gap-6" aria-label="{{ __('offers.builder.checks') }}">
            <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-labelledby="checks-title">
                <h2 id="checks-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('offers.builder.checks') }}</h2>
                @if ($errors === [] && $warnings === [])
                    <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">{{ __('offers.builder.all_clear') }}</p>
                @endif
                <ul class="mt-2 grid gap-2 text-sm">
                    @foreach ($errors as $item)
                        <li class="text-danger-700 dark:text-danger-400"><strong>{{ __('offers.builder.must_fix') }}</strong> {{ $item->message }}</li>
                    @endforeach
                    @foreach ($warnings as $item)
                        <li class="text-warning-700 dark:text-warning-400"><strong>{{ __('offers.builder.check_this') }}</strong> {{ $item->message }}</li>
                    @endforeach
                </ul>
            </section>
            <section class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" aria-labelledby="preview-title">
                <h2 id="preview-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('offers.builder.preview') }}</h2>
                <p class="mt-2 flex gap-4 text-sm">
                    <a class="fi-link inline-flex min-h-11 items-center font-medium text-primary-700 underline dark:text-primary-400" href="{{ $previewPage }}" target="deal-preview">{{ __('offers.preview.phone') }}</a>
                    <a class="fi-link inline-flex min-h-11 items-center font-medium text-primary-700 underline dark:text-primary-400" href="{{ $previewRow }}" target="deal-preview">{{ __('offers.preview.list') }}</a>
                </p>
                {{-- The src carries the deal's updated time, so a saved field reloads the preview. --}}
                <iframe name="deal-preview" title="{{ __('offers.preview.frame') }}" src="{{ $previewPage }}" class="mt-2 h-[36rem] w-full rounded-lg ring-1 ring-gray-950/10 dark:ring-white/10"></iframe>
            </section>
            @if ($editable)
                <div class="grid gap-2">
                    <x-filament::button wire:click="send" :disabled="$errors !== []">{{ __('offers.builder.send') }}</x-filament::button>
                    @if ($errors !== [])
                        <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('offers.builder.send_blocked') }}</p>
                    @endif
                    <p class="text-sm text-gray-700 dark:text-gray-200">{{ __('offers.builder.every_change') }}</p>
                </div>
            @endif
        </aside>
    </div>
</x-filament-panels::page>
