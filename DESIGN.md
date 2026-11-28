# DESIGN.md

The design system for every surface. The member app screen sketches (16 screens, V1) are the visual reference. This file is the rulebook.

## 1. Principles

1. **Savings first.** The number a member cares about (money saved, member price) is always the biggest thing on the screen.
2. **One job per screen.** One primary button. If a screen needs two primary actions, it is two screens.
3. **Built for cheap phones and costly data.** Design for a 360 px wide Android phone, on a slow network, in bright sunlight.
4. **Trust is visible.** Show who verified what, where money goes, and how to get help. Never hide fees.
5. **Configurable look, fixed structure.** Owners change tokens (colour, radius, logo, font). They do not change layout or component structure. This keeps the product usable whatever they pick.

## 2. Tokens

All tokens are CSS custom properties. Defaults live in `resources/css/tokens.css`. Owners override them in Settings → Theme. Overrides are output in an inline `<style>` in the page head, so changing the theme never needs a rebuild. Tailwind is set up to read these variables (`bg-primary` → `var(--color-primary)`).

### Colour

| Token | Default | Use |
|---|---|---|
| `--color-primary` | `#0B5D3B` | Primary buttons, active states, links |
| `--color-primary-strong` | `#073B26` | Gradients, pressed state, dark panels |
| `--color-primary-soft` | `#E3F2EA` | Tinted backgrounds, success badges |
| `--color-primary-tint` | `#F1F8F4` | Icon tiles, selected rows |
| `--color-accent` | `#F2A900` | Group buy, highlights, secondary call to action (with dark text only) |
| `--color-accent-soft` | `#FFF3D1` | Accent badges and banners |
| `--color-accent-ink` | `#8A5D00` | Text on accent-soft |
| `--color-ink` | `#14211B` | Main text |
| `--color-ink-2` | `#4A5A52` | Secondary text |
| `--color-ink-3` | `#67756E` | Hints, meta text (4.5:1 on white) |
| `--color-line` | `#E2E8E4` | Borders, dividers |
| `--color-bg` | `#F6F7F5` | App background |
| `--color-surface` | `#FFFFFF` | Cards, inputs |
| `--color-danger` | `#B3392A` | Errors, destructive actions |
| `--color-danger-soft` | `#FBE7E3` | Error backgrounds |
| `--color-warning` | `#8A5D00` | Warnings (text) |
| `--color-info` | `#1F5FA8` | Information banners |

Rules:
- Text on accent is always `--color-ink`, never white.
- Never show meaning with colour alone. Pair it with an icon or a word.
- The theme editor checks contrast and refuses a primary colour below 4.5:1 against white.

### Type

Font: Inter, self-hosted, variable, one WOFF2 file subset to Latin, Latin Extended and the characters for Hausa (ɓ ɗ ƙ ƴ and capitals), Igbo (ị ọ ụ ṅ) and Yorùbá (ẹ ọ ṣ, tone marks). Budget 40 KB. `font-display: swap`. Owners can switch to the system font stack, which saves data.

| Token | Size / line height | Weight | Use |
|---|---|---|---|
| `display` | 30/36 | 800 | Hero and big money figures |
| `h1` | 26/32 | 800 | Screen title |
| `h2` | 20/26 | 700 | Section title |
| `h3` | 16/22 | 700 | Card title |
| `body` | 16/24 | 400 | Default text. Never smaller for paragraphs. |
| `body-strong` | 15/22 | 600 | List item titles |
| `small` | 13/18 | 400–600 | Meta text, hints |
| `micro` | 12/16 | 700, uppercase, +0.06em | Eyebrows ("STEP 1 OF 3") |

Numbers use tabular figures in tables and money lists.

### Space, shape, depth

- Space scale (4 px base): 4, 8, 12, 16, 20, 24, 32, 40, 56. Screen side padding is 20 px.
- Radius: `--radius-sm` 10 px (chips, small buttons), `--radius` 14 px (inputs, buttons), `--radius-lg` 16 px (cards), `--radius-xl` 20 px (member card, hero cards), pill 999 px.
- Depth: borders, not shadows. One shadow token, `--shadow-pop`, only for sheets, modals and toasts.
- Touch targets: 44 × 44 px minimum. Primary buttons are 54 px tall, full width on mobile.

## 3. Icons and images

- One SVG sprite (`resources/svg/icons.svg`). Use it with `<x-ui.icon name="tag" />`. Line style, 24 px grid, 1.9 px stroke, round caps. Only icons that are in use go in the sprite. The build fails if an unused icon is present.
- Partner logos are uploaded, resized to 128 px and 256 px WebP on upload, and shown in a fixed square tile.
- Illustrations are simple inline SVG built from tokens, with no photos in the member app shell. Photos are allowed in CMS pages and offers, served as WebP with `srcset` and lazy loading.
- No stock photos of people that look like real members or union leaders.

## 4. Layouts

| Layout | Used for | Notes |
|---|---|---|
| `layouts.site` | Public site, union landing pages, help centre | CMS header and footer. Wide content max 1200 px, text max 68 characters. |
| `layouts.app` | Member app | Max width 480 px, centred on large screens. Top bar plus bottom tab bar (Home, Deals, Group buy, Wallet, Me). |
| `layouts.flow` | Sign-up, checkout, onboarding steps | No tab bar. Back button, step eyebrow, sticky footer with the primary action. |
| `layouts.auth` | Staff and partner sign-in | Centred card. |
| Back-office panels | Admin, union portal, partner portal | Filament, themed from the same tokens at runtime. Sidebar navigation, max content 1280 px. |
| `layouts.mail` | Email | Table layout, inline CSS, 600 px, works without images. |

## 5. Components

Blade components live in `resources/views/components/ui/`. Livewire is used only where a component needs server state. Plain Blade otherwise.

| Component | Notes |
|---|---|
| `button` | Variants: primary, accent, outline, ghost, danger. Sizes: md (54 px), sm (40 px). Has a loading state that stops double submit. |
| `icon-button` | 40 px square, needs `label` for screen readers |
| `field` | Wraps label, hint, control and error. Error text sits above the control. Never use placeholder as label. |
| `input`, `select`, `textarea`, `checkbox`, `radio`, `toggle` | Native elements, styled. No custom JavaScript selects. |
| `phone-input` | Fixed +234 prefix, formats as `0803 412 7756`, accepts any common format |
| `otp` | One `input` with `autocomplete="one-time-code"` and `inputmode="numeric"`, drawn as 6 boxes |
| `money` | Formats kobo as `₦1,680`. Strikethrough variant for normal price. |
| `price` | Member price large, normal price struck through, saving as a badge |
| `card`, `list`, `list-item` | List items: icon tile, title, meta, trailing (chevron, badge or amount) |
| `badge`, `chip` | Chips are filters (toggle). Badges are labels (static). |
| `segmented` | 2–3 options, such as Airtime / Data |
| `stepper` | "Step 2 of 3" eyebrow plus progress |
| `progress` | Group buy and onboarding progress. Has a text equivalent. |
| `sheet` | Bottom sheet on mobile, centred modal on desktop. Focus trapped, closes on Esc. |
| `toast` | Polite live region, 4 s, never the only place an error appears |
| `banner` | info, success, warning, danger. Dismissible only if not critical. |
| `empty-state` | Icon, one line saying what is missing, one action |
| `skeleton` | Shown for anything that takes over 300 ms |
| `member-card` | Name, union, branch, member ID, QR code, verified badge. Works offline. |
| `coupon` | QR code, code in monospace, countdown for rotating codes |
| `stat` | Label, value, change. For dashboards. |
| `bar-chart`, `spark` | Inline SVG, server rendered, with a table fallback for screen readers |
| `tab-bar`, `top-bar` | App chrome |
| `help-tip` | Small "?" that opens help for a help key (see [docs/SUPPORT.md](docs/SUPPORT.md) §4) |
| `tour` | Step-by-step guide anchored to help keys. Under 3 KB of Alpine. |

Each component has a page in the internal component gallery (`/admin/ui`, staff only) showing every state.

## 6. States

Every screen and component must define: default, loading, empty, error, offline, and no permission. Forms also define: invalid, submitting, success.

- **Loading:** skeleton, not spinners, for content. Spinner only inside buttons.
- **Offline:** banner "You're offline. Some things may be out of date." Member card, receipts and saved coupons work offline.
- **Errors:** say what happened and what to do, in place. See [ui-copy.md](ui-copy.md) §6.

## 7. Motion

Only to show cause and effect: sheet slide (200 ms), toast fade, progress fill. Easing `cubic-bezier(.2,.8,.2,1)`. Turned off under `prefers-reduced-motion`. No parallax, no autoplay carousels.

## 8. Member app (PWA)

- Installable: web manifest from brand settings (name, colours, icons generated from the uploaded logo).
- Service worker: caches the app shell, fonts, icons, member card and the last 20 receipts. Network-first for everything else. No offline writes except queued "save offer".
- **Data saver** setting (on by default when the browser reports `Save-Data`): no offer images, no font download, smaller pages.
- Install prompt shown after the first successful purchase or redemption, never on first visit.
- Works in Opera Mini's server mode at a basic level: content readable, forms submit without JavaScript where possible.

## 9. Accessibility

WCAG 2.2 AA is the floor.
- Semantic HTML first. ARIA only to fill gaps.
- Every input has a visible label. Errors are linked with `aria-describedby`.
- Focus is visible (2 px `--color-primary` outline with 2 px offset) and moves to the heading on each new screen and to the error summary when a form fails.
- Content reflows at 320 px and at 200% text size without horizontal scroll.
- Language attribute set per locale (`en-NG`, `pcm`, `ha`, `yo`, `ig`).
- Charts have a data table alternative. QR codes always have the code as text next to them.

## 10. Back-office panels

- Filament panels use the same colour tokens, set at runtime from theme settings.
- Tables: 25 rows by default, sticky header, saved filters, bulk actions with confirmation, CSV export (permission-gated).
- Every destructive action asks for confirmation and states the effect: "Delete 3 offers? Members will no longer see them."
- Dashboards: 4 stats across, then 2 columns. No more than 6 widgets per page.
- Forms use sections with a short description. Long forms get a sticky save bar.

## 11. Screen inventory

**Member app:** Welcome and language · Phone and code · Find your union · Prove membership · You're in and member card · Home · Airtime and data · Electricity and TV · Checkout · Success and receipt · Deals · Deal details and coupon · Online deal (link out) · Group buy list · Group buy details · Wallet and history · Receipt · Me · Member card · Inbox · Conversation · Help centre · Help article · Contact us (new ticket) · My requests · Programmes (apply) · Notifications and privacy settings · Download or delete my data · Invite a co-worker.

**Partner portal:** see [docs/PARTNERS.md](docs/PARTNERS.md) §8.

**Union portal:** Overview · Members · Approvals · Member list imports · Offers for my members · Broadcasts · Promo kit · Earnings and statements · Programmes · Help · Settings.

**Admin:** Dashboard · Members · Organisations · Partners and onboarding queue · Offers · Orders and payments · Ledger · Group buys · Programmes · Broadcasts · Inbox · Helpdesk · Help centre · Site builder · Theme · Settings · Translations · Templates · Roles · Integrations · Feature flags · Audit log · System health · Backups.

## 12. Performance and size budgets

| Budget | Limit |
|---|---|
| JS per member app page (gzip) | 60 KB, including Livewire and Alpine |
| CSS (gzip) | 25 KB |
| Font | 40 KB, one file |
| Page weight, first visit, Home | 250 KB |
| Page weight, repeat visit, Home | 40 KB |
| Largest Contentful Paint, mid-range Android, slow 4G | 2.0 s |
| Interaction to Next Paint | 200 ms |
| Server response, cached page | 150 ms |
| Livewire round trip payload | 20 KB |

CI checks bundle sizes on every PR. Lighthouse runs on Home, Deals and Checkout every night.
