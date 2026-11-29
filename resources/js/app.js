// Alpine components for the Blade UI components (resources/views/components/ui).
// Livewire runs Alpine in CSP-safe mode (ADR-014): attribute expressions are plain
// method or property names, and all logic lives here, registered with Alpine.data().

const THEMES = ['auto', 'light', 'dark'];

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    // <dialog class="sheet" x-data="sheet">: opened by any element with
    // data-sheet-open="<dialog id>". showModal() keeps focus inside and Esc closes it;
    // focus returns to the opener.
    Alpine.data('sheet', () => ({
        opener: null,
        init() {
            this.onOpen = (event) => {
                const trigger = event.target.closest('[data-sheet-open]');
                if (trigger && trigger.dataset.sheetOpen === this.$el.id) {
                    event.preventDefault();
                    this.opener = trigger;
                    this.$el.showModal();
                }
            };
            document.addEventListener('click', this.onOpen);
        },
        destroy() {
            document.removeEventListener('click', this.onOpen);
        },
        close() {
            this.$el.close();
        },
        closed() {
            if (this.opener) {
                this.opener.focus();
                this.opener = null;
            }
        },
    }));

    // Polite live region. Shows a message for 4 seconds, from a `toast` window
    // event ({ detail: { message } }) or from data-message on first render.
    Alpine.data('toast', () => ({
        message: '',
        timer: null,
        init() {
            this.onToast = (event) => this.show(event.detail?.message ?? '');
            window.addEventListener('toast', this.onToast);
            if (this.$el.dataset.message) {
                this.show(this.$el.dataset.message);
            }
        },
        destroy() {
            window.removeEventListener('toast', this.onToast);
        },
        show(message) {
            this.message = String(message);
            clearTimeout(this.timer);
            this.timer = setTimeout(() => {
                this.message = '';
            }, 4000);
        },
        get visible() {
            return this.message !== '';
        },
    }));

    // A value with a Copy button. The button says "Copied" for 2 seconds.
    Alpine.data('copyRow', () => ({
        copied: false,
        async copy() {
            const value = this.$refs.value.textContent.trim();
            try {
                await navigator.clipboard.writeText(value);
                this.copied = true;
                setTimeout(() => {
                    this.copied = false;
                }, 2000);
            } catch {
                const range = document.createRange();
                range.selectNodeContents(this.$refs.value);
                window.getSelection()?.removeAllRanges();
                window.getSelection()?.addRange(range);
            }
        },
        get label() {
            return this.copied ? this.$root.dataset.copied : this.$root.dataset.copy;
        },
        get status() {
            return this.copied ? this.$root.dataset.copied : '';
        },
    }));

    // Time left as text, from data-until (ISO date). Not a live region: it is
    // not announced every second.
    Alpine.data('countdown', () => ({
        text: '',
        init() {
            this.until = Date.parse(this.$el.dataset.until ?? '');
            this.tick();
            this.timer = setInterval(() => this.tick(), 1000);
        },
        destroy() {
            clearInterval(this.timer);
        },
        tick() {
            const left = Math.max(0, Math.floor((this.until - Date.now()) / 1000));
            const minutes = Math.floor(left / 60);
            const seconds = String(left % 60).padStart(2, '0');
            this.text = (this.$el.dataset.template ?? ':time').replace(':time', `${minutes}:${seconds}`);
            if (left === 0) {
                clearInterval(this.timer);
            }
        },
    }));

    // A banner the member can close (never a danger banner).
    Alpine.data('dismissible', () => ({
        open: true,
        dismiss() {
            this.open = false;
        },
    }));

    // <form x-data="autoSubmit">: sends the form as soon as one of its controls
    // changes (a language select, the appearance radios). The form keeps a visible
    // submit button for people without JavaScript.
    Alpine.data('autoSubmit', () => ({
        init() {
            this.onChange = () => this.$el.requestSubmit();
            this.$el.addEventListener('change', this.onChange);
        },
        destroy() {
            this.$el.removeEventListener('change', this.onChange);
        },
    }));

    // <div x-data="filePicked"> around a file input: shows the chosen file's name in
    // its [data-file-name] line (data-chosen holds the words, with :name). Without
    // JavaScript the form still sends the file.
    Alpine.data('filePicked', () => ({
        init() {
            const input = this.$el.querySelector('input[type=file]');
            const line = this.$el.querySelector('[data-file-name]');
            if (!input || !line) return;
            this.onChange = () => {
                const file = input.files && input.files[0];
                line.textContent = file ? (line.dataset.chosen || '').replace(':name', file.name) : '';
                line.hidden = !file;
            };
            input.addEventListener('change', this.onChange);
            this.input = input;
        },
        destroy() {
            if (this.input) this.input.removeEventListener('change', this.onChange);
        },
    }));

        // Light, dark or follow the device. Sets <html data-theme> and the `theme`
    // cookie, so the next page is served in the same theme.
    Alpine.data('themeToggle', () => ({
        pick(event) {
            const theme = event.target.value;
            if (!THEMES.includes(theme)) {
                return;
            }
            document.documentElement.dataset.theme = theme;
            const secure = window.location.protocol === 'https:' ? '; secure' : '';
            document.cookie = `theme=${theme}; path=/; max-age=31536000; samesite=lax${secure}`;
        },
    }));
});

// The offline bar (x-ui.offline-bar) shows while the browser has no connection.
function updateOfflineBars() {
    for (const bar of document.querySelectorAll('[data-offline-bar]')) {
        bar.hidden = navigator.onLine;
    }
}
window.addEventListener('online', updateOfflineBars);
window.addEventListener('offline', updateOfflineBars);
document.addEventListener('DOMContentLoaded', updateOfflineBars);

// The member app's service worker (/sw.js): the app shell and the offline page.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});

        // The Card tab names the saved card (ADR-034); fetching it lets the worker
        // keep the copy that opens without data.
        const card = document.querySelector('meta[name="offline-card"]')?.content;
        if (card && navigator.serviceWorker.controller) {
            fetch(card, { credentials: 'same-origin' }).catch(() => {});
        }
    });
}
