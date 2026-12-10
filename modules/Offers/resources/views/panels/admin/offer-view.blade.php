{{-- One deal for review (S5.14): the member view, guardrails, the partner's flags, versions. --}}
@php($card = 'rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10')
@php($h2 = 'text-base font-semibold text-gray-950 dark:text-white')
<div class="grid gap-6 lg:grid-cols-2">
    <section class="{{ $card }}" aria-labelledby="offer-member">
        <h2 id="offer-member" class="{{ $h2 }}">{{ __('offers.admin.member_view') }}</h2>
        <div class="member-preview mt-4 grid gap-4"><x-offers::deal-ticket :deal="$deal" /><x-offers::deal-details :deal="$deal" /><x-offers::deal-where :deal="$deal" /></div>
    </section>
    <div class="grid content-start gap-6">
        <section class="{{ $card }}" aria-labelledby="offer-checks">
            <h2 id="offer-checks" class="{{ $h2 }}">{{ __('offers.builder.checks') }}</h2>
            <p class="mt-2 text-sm text-gray-700 dark:text-gray-200">{{ $partner }}</p>
            @if ($note !== null)
                <p class="mt-2 text-sm">{{ __('offers.admin.last_note', ['note' => $note]) }}</p>
            @endif
            <ul class="mt-2 grid gap-2 text-sm">
                @forelse ([...$errors, ...$warnings] as $item)
                    <li>{{ $item->error ? __('offers.builder.must_fix') : __('offers.builder.check_this') }} {{ $item->message }}</li>
                @empty
                    <li>{{ __('offers.builder.all_clear') }}</li>
                @endforelse
                @foreach ($flags as $flag)
                    <li>{{ __('offers.admin.flag', ['flag' => $flag]) }}</li>
                @endforeach
                <li>{{ __('offers.admin.health', ['band' => $health ?? __('offers.admin.health_none')]) }}</li>
            </ul>
        </section>
        <section class="{{ $card }}" aria-labelledby="offer-versions">
            <h2 id="offer-versions" class="{{ $h2 }}">{{ __('offers.admin.versions') }}</h2>
            <ul class="mt-2 grid gap-1 text-sm">
                @forelse ($versions as $v)
                    <li>{{ __('offers.admin.version_line', ['version' => $v['version'], 'status' => $v['status'], 'when' => $v['when']]) }}</li>
                @empty
                    <li>{{ __('offers.admin.no_versions') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
