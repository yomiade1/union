{{--
    Livewire's CSP-safe Alpine build (ADR-014) refuses global objects and arrow
    functions in expressions. Filament passes component config as JSON.parse('...'),
    so the panel gets a document-scope JSON helper that only parses and stringifies,
    plus Alpine.data() components for the Filament views overridden under
    resources/views/vendor/filament-panels. No eval is involved.
--}}
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    document.addEventListener('alpine:init', function () {
        var json = {
            parse: function (text) { return JSON.parse(text); },
            stringify: function (value) { return JSON.stringify(value); },
        };
        window.Alpine.addScopeToNode(document, {
            JSON: json,
            filamentStopIfDisabled: function (event, el) {
                if (el.hasAttribute('aria-disabled')) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            },
            filamentActionModalClosed: function (event, wire, id, parentActions) {
                if (event.detail.id === id) {
                    wire.unmountAction(parentActions);
                }
            },
        });

        window.Alpine.data('filamentThemeSwitcher', function () {
            return {
                theme: null,
                init: function () {
                    var self = this;
                    this.$watch('theme', function () {
                        self.$dispatch('theme-changed', self.theme);
                    });
                    this.theme = window.localStorage.getItem('filament:theme:mode') || this.$el.dataset.defaultTheme;
                },
            };
        });

        window.Alpine.data('filamentDatabaseNotifications', function () {
            return {
                opened: function (event) {
                    if (event.detail.id === 'database-notifications' && ! this.$wire.isOpen) {
                        this.$wire.set('isOpen', true);
                    }
                },
                closed: function (event) {
                    if (event.detail.id === 'database-notifications') {
                        this.$wire.set('isOpen', false, false);
                    }
                },
            };
        });
    });

    document.addEventListener('DOMContentLoaded', function () {
        var holder = document.querySelector('[data-filament-error-notifications]');
        if (holder) {
            window.filamentErrorNotifications = JSON.parse(holder.dataset.filamentErrorNotifications);
        }
    });
</script>
