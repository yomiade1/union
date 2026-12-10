{{-- "You're live" (S5.05, PARTNERS §5 Stage 6): shown on the portal home once the partner is live; the dashboard replaces it in M7. --}}
<x-filament::section class="mb-6">
    <div class="grid gap-2" data-help="partners.portal.live">
        <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ __('partners.live.title') }}</h2>
        <p class="font-medium text-gray-950 dark:text-white">{{ __('partners.live.next') }}</p>
        <ol class="list-decimal ps-5 text-gray-700 dark:text-gray-200">
            <li>{{ __('partners.live.steps.sticker') }}</li>
            <li>{{ __('partners.live.steps.cashiers') }}</li>
            <li>{{ __('partners.live.steps.deal') }}</li>
        </ol>
    </div>
</x-filament::section>
