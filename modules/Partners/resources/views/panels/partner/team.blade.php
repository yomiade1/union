{{-- The Team and Team requests tabs (S5.08): plain links, so they work without JavaScript. --}}
<nav aria-label="{{ __('partners.team.title') }}">
    <x-filament::tabs>
        @foreach ($tabs as $tab)
            <x-filament::tabs.item tag="a" :href="$tab['url']" :active="$tab['active']" :badge="$tab['badge']">
                {{ $tab['label'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
</nav>
