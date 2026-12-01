{{--
    Bank account (S4.17, ADR-043): the newest account (last 4 digits only), the
    native form posted to partners.bank.store with the password typed again,
    and the bank letter upload when the name could not be checked or did not
    match. No Livewire or JavaScript is involved.
--}}
@php($input = 'block min-h-11 w-full max-w-md rounded-lg border-0 bg-white px-3 text-base text-gray-950 ring-1 ring-gray-950/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20')
@php($label = 'text-sm font-medium text-gray-950 dark:text-white')
@php($hint = 'text-sm text-gray-600 dark:text-gray-300')
@php($error = 'text-sm font-medium text-danger-700 dark:text-danger-400')
<x-filament-panels::page>
    <div class="fi-partner-checklist grid max-w-2xl gap-6">
        @if ($problems->isNotEmpty())
            <div class="rounded-xl bg-white p-6 shadow-sm ring-2 ring-danger-600 dark:bg-gray-900" role="alert" aria-labelledby="bank-errors-title" tabindex="-1" autofocus data-error-summary>
                <h2 id="bank-errors-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('core.ui.error_summary.title') }}</h2>
                <ul class="mt-2 list-disc ps-5">
                    @foreach ($problems->keys() as $field)
                        <li><a class="font-medium text-danger-700 underline dark:text-danger-400" href="#{{ $field === 'account' ? 'bank-current' : $field }}">{{ $problems->first($field) }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-filament::section id="bank-current" tabindex="-1">
            <div class="grid gap-2">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.bank.current') }}</h2>
                @if ($account === null)
                    <p class="text-gray-700 dark:text-gray-200">{{ __('partners.bank.none') }}</p>
                @else
                    <p class="text-gray-950 dark:text-white">
                        {{ $account['summary'] }}@if ($account['name'] !== null) · {{ $account['name'] }}@endif
                    </p>
                    <p class="flex flex-wrap gap-2">
                        <x-filament::badge :color="$account['statusColor']">{{ $account['status'] }}</x-filament::badge>
                        @if ($account['result'] !== null)
                            <x-filament::badge :color="match ($account['result']) { 'match' => 'success', 'close' => 'warning', default => 'danger' }">{{ __('partners.bank.result.'.$account['result']) }}</x-filament::badge>
                        @endif
                    </p>
                @endif
            </div>
        </x-filament::section>

        @if ($note !== null)
            <div role="status">
                <x-filament::callout :color="$letter !== null ? 'info' : 'warning'" :heading="$note" />
            </div>
        @endif

        @if ($letter !== null)
            <section class="grid gap-4" aria-labelledby="letter-title">
                <h2 id="letter-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ __('partners.bank.letter_title') }}</h2>
                <form method="post" action="{{ $letter['action'] }}" enctype="multipart/form-data" class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
                    @csrf
                    <div class="grid gap-6">
                        <div class="grid gap-2">
                            <label for="file" class="{{ $label }}">{{ __('partners.bank.letter') }}</label>
                            <p id="file-hint" class="{{ $hint }}">{{ $letter['hint'] }}</p>
                            @if ($problems->has('file'))
                                <p id="file-error" class="{{ $error }}">{{ $problems->first('file') }}</p>
                            @endif
                            <input id="file" name="file" type="file" accept="{{ $letter['accept'] }}" required
                                aria-describedby="file-hint{{ $problems->has('file') ? ' file-error' : '' }}"
                                @if ($problems->has('file')) aria-invalid="true" @endif
                                class="block min-h-11 w-full rounded-lg text-sm text-gray-950 ring-1 ring-gray-950/10 file:me-4 file:min-h-11 file:rounded-s-lg file:border-0 file:bg-gray-100 file:px-4 file:font-medium file:text-gray-950 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 dark:text-white dark:ring-white/20 dark:file:bg-white/10 dark:file:text-white">
                        </div>
                        <div>
                            <x-filament::button type="submit" class="min-h-11">{{ __('partners.bank.letter_upload') }}</x-filament::button>
                        </div>
                    </div>
                </form>
            </section>
        @endif

        @if ($editable)
            <section class="grid gap-4" aria-labelledby="bank-form-title">
                <h2 id="bank-form-title" class="text-base font-semibold text-gray-950 dark:text-white">{{ $account === null ? __('partners.bank.add') : __('partners.bank.change') }}</h2>
                <form method="post" action="{{ $storeUrl }}" class="grid gap-6 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" novalidate>
                    @csrf
                    @if ($banks !== [])
                        <div class="grid gap-2">
                            <label for="bank" class="{{ $label }}">{{ __('partners.bank.bank') }}</label>
                            @if ($problems->has('bank'))
                                <p id="bank-error" class="{{ $error }}">{{ $problems->first('bank') }}</p>
                            @endif
                            <select id="bank" name="bank" required class="{{ $input }}"
                                @if ($problems->has('bank')) aria-invalid="true" aria-describedby="bank-error" @endif>
                                <option value="">{{ __('partners.bank.choose') }}</option>
                                @foreach ($banks as $code => $name)
                                    <option value="{{ $code }}" @selected((string) $oldBank === (string) $code)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="bank" value="">
                        <div class="grid gap-2">
                            <label for="bank_name" class="{{ $label }}">{{ __('partners.bank.bank_name') }}</label>
                            <p id="bank_name-hint" class="{{ $hint }}">{{ __('partners.bank.bank_name_hint') }}</p>
                            @if ($problems->has('bank_name'))
                                <p id="bank_name-error" class="{{ $error }}">{{ $problems->first('bank_name') }}</p>
                            @endif
                            <input id="bank_name" name="bank_name" type="text" value="{{ $oldBankName }}" maxlength="100" required autocomplete="off"
                                aria-describedby="bank_name-hint{{ $problems->has('bank_name') ? ' bank_name-error' : '' }}"
                                @if ($problems->has('bank_name')) aria-invalid="true" @endif
                                class="{{ $input }}">
                        </div>
                    @endif

                    <div class="grid gap-2">
                        <label for="number" class="{{ $label }}">{{ __('partners.bank.number') }}</label>
                        <p id="number-hint" class="{{ $hint }}">{{ __('partners.bank.number_hint') }}</p>
                        @if ($problems->has('number'))
                            <p id="number-error" class="{{ $error }}">{{ $problems->first('number') }}</p>
                        @endif
                        <input id="number" name="number" type="text" inputmode="numeric" maxlength="13" required autocomplete="off"
                            aria-describedby="number-hint{{ $problems->has('number') ? ' number-error' : '' }}"
                            @if ($problems->has('number')) aria-invalid="true" @endif
                            class="{{ $input }}">
                    </div>

                    <div class="grid gap-2">
                        <label for="password" class="{{ $label }}">{{ __('partners.bank.password') }}</label>
                        <p id="password-hint" class="{{ $hint }}">{{ __('partners.bank.password_hint') }}</p>
                        @if ($problems->has('password'))
                            <p id="password-error" class="{{ $error }}">{{ $problems->first('password') }}</p>
                        @endif
                        <input id="password" name="password" type="password" required autocomplete="current-password"
                            aria-describedby="password-hint{{ $problems->has('password') ? ' password-error' : '' }}"
                            @if ($problems->has('password')) aria-invalid="true" @endif
                            class="{{ $input }}">
                    </div>

                    <div>
                        <x-filament::button type="submit" class="min-h-11">{{ __('partners.bank.save') }}</x-filament::button>
                    </div>
                </form>
            </section>
        @else
            <x-filament::callout color="info" :heading="__('partners.bank.errors.live')" />
        @endif
    </div>
</x-filament-panels::page>
