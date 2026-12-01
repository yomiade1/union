{{-- The privacy line above the approvals queue (prototype info banner). --}}
<div class="flex gap-3 rounded-xl bg-white p-4 text-sm text-gray-700 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:text-gray-200 dark:ring-white/10" role="note">
    <x-filament::icon icon="heroicon-o-information-circle" class="h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400" />
    <p>{{ __('members.approvals.private', ['days' => $days]) }}</p>
</div>
