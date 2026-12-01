# DESIGN.md

The design system for every surface. The direction is called **Passbook** (ADR-017).

This file is the rulebook. [docs/design/passbook-prototype.html](docs/design/passbook-prototype.html) is the picture: a clickable prototype of about 45 screens in light and dark themes. Open it in a browser (it works offline). When you build a screen, match the prototype. If the prototype and this file disagree, this file wins; fix the prototype in the same PR.

## 1. Principles

1. **Savings first.** The number a member cares about (money saved, member price) is always the biggest thing on the screen. The yellow highlighter marks it and nothing else.
2. **One job per screen.** One primary button. If a screen needs two primary actions, it is two screens.
3. **Built for cheap phones and costly data.** Design for a 360 px wide Android phone, on a slow network, in bright sunlight. Navy ink on paper, system fonts, no pictures in the app shell.
4. **Trust is visible.** Show who checked what, where money goes, and how to get help. Never hide fees. The look borrows from things members already trust: the union passbook, the payslip, the paper ticket.
5. **Configurable look, fixed structure.** Owners change the brand name, logo, ink colour, highlighter colour, radius and font. They do not change layout or component structure. This keeps the product usable whatever they pick.
6. **Meaning has fixed colours.** Green means "it worked". Success, warning, danger and info never follow the brand colours.

## 2. Tokens

All tokens are CSS custom properties. Defaults live in `resources/css/tokens.css`. Owners override the brand tokens in Appearance → Theme. Overrides are output in an inline `<style>` in the page head, so changing the theme never needs a rebuild. Tailwind is set up to read these variables (`bg-primary` → `var(--color-primary)`).

### Colour

**Brand tokens** (owners can change the ones marked ✎; the rest are worked out from them).

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-primary` ✎ | `#14213D` | `#EEF1F8` | Primary buttons, selected chips, progress fill. The "ink". |
| `--color-primary-strong` | `#0A1226` | `#FFFFFF` | Pressed and hover state |
| `--color-primary-soft` | `#E4E9F5` | `#1E2A47` | Soft fills, avatar |
| `--color-primary-tint` | `#EEF1F8` | `#172038` | Hover rows |
| `--color-on-primary` | `#FFFFFF` | `#101A2E` | Text on primary |
| `--color-link` ✎ | `#1D42C2` | `#9DB5FF` | Links, text buttons |
| `--color-accent` ✎ | `#FFD21F` | `#FFD21F` | The highlighter: saving stubs, group buys, centre tab, current page in back office |
| `--color-accent-soft` | `#FFF1B0` | `#3B3208` | Saving chips, selected option |
| `--color-accent-ink` | `#5E4700` | `#FFE270` | Text on accent-soft where ink is too heavy |
| `--color-on-accent` | `#14213D` | `#14213D` | Text on accent |
| `--color-panel` | `#14213D` | `#1B2848` | Dark panels: member card header, welcome poster, back-office side rail. Stays dark in both themes. |
| `--color-panel-strong` | `#0A1226` | `#101A33` | |
| `--color-on-panel` | `#FFFFFF` | `#FFFFFF` | |
| `--color-on-panel-2` | `#C5CDE0` | `#C5CDE0` | Secondary text on panels |

**Neutral tokens**

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-ink` | `#101A2E` | `#F1F3F8` | Main text, control edges |
| `--color-ink-2` | `#404B60` | `#BAC2D3` | Secondary text, hints, meta text |
| `--color-ink-3` | `#566176` | `#9CA6BA` | Placeholder text. On `--color-surface` only. |
| `--color-line` | `#E0DBD0` | `#263049` | Dividers. Decoration only: never the only edge of a control. |
| `--color-line-strong` | `#7F796D` | `#7C8598` | Edges that must be seen (3:1 or more) |
| `--color-bg` | `#F5F2EA` | `#0B111F` | App background. The "paper". |
| `--color-surface` | `#FFFFFF` | `#131B2E` | Cards, inputs, sheets |
| `--color-surface-2` | `#FAF8F3` | `#19223A` | Insets |

**Meaning tokens** (fixed; never themed)

| Token | Light | Dark | Use |
|---|---|---|---|
| `--color-success` / `-soft` | `#0A6B3D` / `#DCF2E4` | `#62D49B` / `#11382A` | Confirmed, sent, accepted |
| `--color-danger` / `-soft` | `#B42318` / `#FDE8E5` | `#FF9E94` / `#47201C` | Errors, destructive actions |
| `--color-on-danger` | `#FFFFFF` | `#3A0D08` | Text on danger buttons |
| `--color-warning` / `-soft` | `#8A4B00` / `#FFEFD9` | `#F3B562` / `#3D2A0E` | Warnings |
| `--color-info` / `-soft` | `#1D42C2` / `#E4EAFB` | `#9DB5FF` / `#18244A` | Information |
| `--color-focus` / `--color-focus-halo` | `#1D42C2` / `#FFFFFF` | `#FFD21F` / `#0B111F` | Focus ring. Inside a dark panel the ring is `#FFD21F` with a panel-colour halo. |

Rules:
- Yellow marks money saved or a price worth acting on. Do not use it for decoration, for warnings or as a general fill.
- Text on accent is always `--color-on-accent`, never white.
- Never show meaning with colour alone. Pair it with an icon or a word.
- Every control (input, select, chip, option, toggle, outline button) has an edge of `--color-ink` or `--color-line-strong`. `--color-line` is for dividers only.
- Hint and meta text use `--color-ink-2`.
- The dark theme is a chosen palette, not an automatic flip. It follows the device setting; members can also set it under Me.
- The theme editor works out `-strong`, `-soft`, `-tint` and the `on-` colours from the three ✎ colours. It picks ink or white for `on-primary` and `on-accent`, whichever has more contrast. It refuses a colour when: primary has under 4.5:1 with its `on-` colour, link has under 4.5:1 on surface or bg, or accent has under 4.5:1 with its `on-` colour.
- Every pair in the contrast table of the prototype ("Tokens and components" page) must pass in both themes. `modules/Core/tests/Unit/ThemeContrastTest.php` holds the same list.

### Type

Font: the system font stack (`system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", sans-serif`). No font download. Members read text in the font their phone already uses, and all Hausa, Igbo and Yorùbá letters are covered by the phone.

Owners can switch to Inter in the theme editor (`theme.font = inter`). Inter is self-hosted, variable, split by `unicode-range` so a page downloads only the files it needs. Budget 40 KB for the Latin file. `font-display: swap`.

| Token | Size / line height | Weight | Use |
|---|---|---|---|
| `display` | 44/48 | 700, −0.02em | Hero and big money figures |
| `h1` | 28/34 | 700, −0.02em | Screen title |
| `h2` | 20/26 | 700 | Section title |
| `h3` | 17/24 | 700 | Card title |
| `body` | 16/24 | 400 | Default text. Never smaller for paragraphs. |
| `body-strong` | 16/22 | 600 | List item titles |
| `small` | 14/20 | 400–700 | Meta text, hints. The smallest size for anything people must read. |
| `eyebrow` | 14/20 | 600 | Step and section eyebrows ("Step 1 of 3"). Sentence case, not capitals. |
| `code` | 32/38 mono | 700, +0.08em | Deal codes, cashier input |

Sizes are in `rem`. Numbers use tabular figures everywhere money is shown. Member IDs, codes, account numbers and receipt amounts use the system monospace stack.

### Space, shape, depth

- Space scale (4 px base): 4, 8, 12, 16, 20, 24, 32, 40, 56. Screen side padding is 20 px.
- Radius: `--radius-sm` 6 px (chips, badges, stubs), `--radius` 10 px (inputs, buttons, tiles), `--radius-lg` 12 px (cards, tickets), `--radius-xl` 18 px (member card, sheets), pill 999 px (toggles, counts). Owners set `--radius` (6–16 px); the others scale with it.
- Edges: 1.5 px `--color-ink` on controls, tiles, tickets and the member card. 1 px `--color-line` for dividers. A ruled list has a 2 px ink rule on top and a 1 px strong line below.
- Depth: edges, not shadows. One shadow token, `--shadow-pop`, only for sheets, modals and toasts.
- Touch targets: 44 × 44 px minimum. Primary buttons are 56 px tall, full width on mobile. Small buttons and icon buttons are 44 px.

## 3. Icons and images

- One SVG sprite, built by `scripts/build-sprite.mjs` from one file per icon in `resources/svg/icons/` into `public/build/icons.svg`. Use it with `<x-ui.icon name="tag" />` (or `icon="tag"` on another `x-ui` component). Line style, 24 px grid, 1.9 px stroke, round caps. Only icons that are in use go in the sprite. The build fails if an unused icon is present or a used one is missing; names chosen at runtime are listed in `resources/svg/dynamic-icons.txt`. The prototype's sprite is the starting set.
- Partner logos are uploaded, resized to 128 px and 256 px WebP on upload, and shown in a round tile with an ink edge. Until a logo loads, the tile shows the partner's initials.
- Illustrations are simple inline SVG built from tokens, with no photos in the member app shell. Photos are allowed in CMS pages and offers, served as WebP with `srcset` and lazy loading.
- No stock photos of people that look like real members or union leaders.
- The brand mark is the uploaded logo. With no logo, it is the first letter of `brand('short_name')` in a round panel-colour tile.

## 4. Layouts

| Layout | Used for | Notes |
|---|---|---|
| `layouts.site` | Public site, union landing pages, help centre | CMS header and footer. Wide content max 1200 px, text max 68 characters. |
| `layouts.app` | Member app | Max width 480 px, centred on large screens. Top bar plus bottom tab bar: **Home, Deals, Card, Wallet, Me**. Card is the raised centre tab. |
| `layouts.flow` | Joining, checkout, any step-by-step task | No tab bar. Back button, step eyebrow with a progress rule, sticky footer with the primary action. |
| `layouts.auth` | Staff and partner sign-in | Centred card on paper. |
| `layouts.cashier` | Partner "Check a code" | Hand-built, phone first. Title, shop, one big input. No tab bar. |
| Back-office panels | Admin, union portal, partner portal | Filament, themed from the same tokens at runtime. Navy side rail, yellow marker on the current page, max content 1280 px. |
| `layouts.mail` | Email | Table layout, inline CSS, 600 px, works without images. |

Top bar rules: top-level screens show the brand mark, messages (with unread count) and help. Pushed screens show back, the screen title as the `h1`, and help. Help is in the same place on every screen.

Group buys have no tab. They live in Deals (a row at the top of the list) and on Home ("Closing soon"). This keeps the tab bar useful between campaigns.

## 5. Components

Blade components live in `resources/views/components/ui/`. Livewire is used only where a component needs server state. Plain Blade otherwise. Class names and markup follow the prototype.

| Component | Notes |
|---|---|
| `button` | Variants: primary, accent, outline, ghost, danger. Sizes: md (56 px), sm (44 px). Has a loading state that stops double submit. A disabled button says why, in text next to it. |
| `icon-button` | 44 px square, needs `label` for screen readers. Toggle buttons (save a deal) use `aria-pressed`. |
| `field` | Wraps label, hint, error and control. Error text sits above the control with an icon. Never use placeholder as label. |
| `error-summary` | "There is a problem" box at the top of a failed form. Lists each error as a link to its field. Takes focus. |
| `input`, `select`, `textarea`, `checkbox`, `radio`, `toggle` | Native elements, styled. No custom JavaScript selects. Toggles are checkboxes with `role="switch"`. |
| `option` | A radio or checkbox drawn as a full-width row with title, meta and a trailing price or icon. For plans, payment methods, pickup slots. |
| `phone-input` | Fixed +234 prefix, formats as `0803 412 7756`, accepts any common format |
| `code-input` | One `input` with `autocomplete="one-time-code"` and `inputmode="numeric"`, drawn as 6 boxes |
| `search` | Input with a leading icon and a visible or screen-reader label |
| `file-capture` | Styled file input for payslips and documents. Opens the camera on phones. Shows what was chosen. |
| `money` | Formats kobo as `₦1,680`. Strikethrough variant for normal price. |
| `price` | Member price large, normal price struck through, saving as a highlighted chip |
| `saving` | "You save ₦320" on the highlighter. The only inline use of yellow in text. |
| `card`, `list`, `list-item` | Lists are ruled, not boxed. List items: lead (tile, logo or stub), title, meta, trailing (chevron, badge, amount or button). |
| `tile`, `logo`, `avatar` | 44 px square or round holders for an icon, a partner logo or initials |
| `stub` | The yellow saving block that leads a deal row ("15% off"). Notched like a ticket stub. |
| `ticket` | Deal header and code sheet: yellow top with the saving, dashed tear line, white body |
| `slip` | Paper slip with a torn edge: checkout summary and receipts. Amounts in monospace. |
| `savings-record` | The Home panel: saved this month (display size, highlighted), total saved, 6-month bars, wallet balance, stamp |
| `badge`, `chip` | Chips are filters (toggle, `aria-pressed`, tick when on). Badges are labels (static). |
| `segmented` | 2–3 options, such as Data / Airtime. Radio inputs underneath. |
| `stepper` | "Step 2 of 3" eyebrow plus a progress rule |
| `steps` | Vertical timeline with done, current and to-do states (verification, payment, applications), and a numbered variant for "how it works" |
| `progress` | Group buy and setup progress. Ink edge, count in words beside it. |
| `key-value` | Definition list with dashed rules, for receipts and details |
| `copy-row` | A value in monospace with a Copy button (codes, account numbers, links) |
| `countdown` | Time left as text ("New code in 24:10"). Not announced every second. |
| `sheet` | Bottom sheet on mobile, centred modal on desktop. Focus trapped, closes on Esc, returns focus to the opener. |
| `toast` | Polite live region, 4 s, never the only place an error appears |
| `banner` | info, success, warning, danger. Colour bar on the left plus an icon. Dismissible only if not critical. |
| `trust-note` | One line with a shield or lock icon, for the safety copy in ui-copy.md §7 |
| `empty-state` | Icon, one line saying what is missing, one action |
| `skeleton` | Shown for anything that takes over 300 ms |
| `member-card` | Panel-colour header with brand and "Confirmed member" (or "Retired member"), yellow rule, then name, union, branch, member ID, valid-until date and QR code. Works offline. As built (S3.14): `<x-members::member-card :card :qr size>` with a `CardView`; `size="full"` on the Card tab (QR in its own `.qrbox` below, with the card number in groups of four), `size="mini"` on the done screen (`.qrmini` inside the card). The QR is inline SVG from `CardQr` (card number only; no style attribute, CSP-safe). |
| `coupon` | A `ticket` with the code in monospace, the QR code, time left and the member's name and card ending |
| `result` | Cashier result: accepted (success) or not (danger), with an icon, a heading and what to do |
| `stat` | Label, value, change. For dashboards. Sits on a ruled line. |
| `bar-chart`, `spark` | Inline SVG, server rendered, one colour, 4 px rounded tops, a label on the latest value only, a table for screen readers. As built (S3.17): `<x-ui.bar-chart :items :caption>` with `items` a list of `{label, value: int, display}` (and optional `label-head`, `value-head` for the table); `viewBox` 0 0 264 84, `aria-hidden`, 26 px bars with a 4 px minimum height, every bar but the last `.dim`, a `<title>` per bar, then `table.sr` with the caption. Heights are SVG attributes, never inline style. In the savings `book` on Home (`--bar` is ink there). |
| `table` | Back-office tables outside Filament: ruled header, row headers, scrolls sideways inside a focusable region |
| `tab-bar`, `top-bar` | App chrome |
| `install-prompt` | "Add :brand to your home screen" card, shown after the first purchase or redemption |
| `offline-bar` | "You're offline. Some things may be out of date." |
| `help-tip` | Small "?" that opens help for a help key (see [docs/SUPPORT.md](docs/SUPPORT.md) §4) |
| `tour` | Step-by-step guide anchored to help keys. Under 3 KB of Alpine. |

Each component has a page in the internal component gallery (`/admin/ui`, staff only) showing every state in both themes.

## 6. States

Every screen and component must define: default, loading, empty, error, offline, and no permission. Forms also define: invalid, submitting, success. The prototype's "Loading, empty, error, offline" screen shows each one.

- **Loading:** skeleton, not spinners, for content. Spinner only inside buttons.
- **Offline:** the offline bar. Member card, receipts and saved codes work offline.
- **Errors:** say what happened and what to do, in place. See [ui-copy.md](ui-copy.md) §6.
- **Waiting:** show the steps with times ("Your union checks its member list. Usually less than 24 hours.").

## 7. Motion

Only to show cause and effect: sheet slide (200 ms), toast fade, progress fill. Easing `cubic-bezier(.2,.8,.2,1)`. Turned off under `prefers-reduced-motion`. No parallax, no autoplay carousels.

## 8. Member app (PWA)

- Installable: web manifest built from brand settings at request time (name, short name, colours, icons made from the uploaded logo). A brand change reaches installed apps the next time the phone checks the manifest.
- Service worker: caches the app shell, icons, member card and the last 20 receipts. Network-first for everything else. No offline writes except queued "save deal".
- **Data saver** setting (on by default when the browser reports `Save-Data`): no deal images, no font download, smaller pages.
- Install prompt shown after the first successful purchase or redemption, never on first visit.
- As built in M2 (S2.12): the service worker precaches only the app shell (`/offline`, the built `app.css` and `app.js`, the icon sprite, `/app-icon.svg`) in `app-shell-{version}` and drops older `app-shell-*` caches on activate. Same-origin GET only, never `/admin`, `/union`, `/livewire`, `/install` or `/sign-in*`. Page loads are network-first and fall back to the cached `/offline` page; `/build/*` and app icons are cache-first; everything else goes to the network. No offline writes. The member card joins the cache in M3, receipts in M6.
- As built in M3 (S3.15, ADR-034): the member card is kept in its own cache `member-card-v1`, holding one entry keyed `/app/card/offline`. The Card tab of a confirmed member has `<meta name="offline-card">`; once a service worker controls the page, `app.js` fetches that page once after `load`. The worker fetches `/app/card/offline` network-first and stores it only on a 200 from that page with `X-Card-Cacheable: 1`; any other answer (404, a redirect to sign-in) deletes the cache; a network error changes nothing. A page load of `/app/card` that fails gets the saved copy while its `X-Card-Expires` (unix seconds, `members.card.offline_days`) is ahead, else `/offline` (an expired copy is deleted). Any page load whose answer has `X-Clear-Offline: card` (welcome, `/sign-in`, `/sign-in/code`, and so the redirect after sign-out) deletes the cache before the page shows; sign-in pages are read for that header only and never cached. `/app/card` itself and every other member page are never cached; `activate` keeps `member-card-v1`. The rules are tested by `tests/js/sw.test.mjs` under Node's test runner against the rendered worker.
- Works in Opera Mini's server mode at a basic level: content readable, forms submit without JavaScript where possible.

## 9. Accessibility

WCAG 2.2 AA is the floor.
- Semantic HTML first. ARIA only to fill gaps.
- Every input has a visible label. Errors are linked with `aria-describedby` and listed in the error summary.
- Focus is visible (2 px `--color-focus` outline, 2 px offset, 4 px halo) and moves to the `h1` on each new screen and to the error summary when a form fails. Sticky footers and the tab bar never cover the focused element.
- Content reflows at 320 px and at 200% text size without horizontal scroll.
- Works in forced-colours mode: controls keep an edge, selected states keep an outline.
- Language attribute set per locale (`en-NG`, `pcm`, `ha`, `yo`, `ig`).
- Charts have a data table alternative. QR codes always have the code as text next to them.
- Codes can be pasted. No puzzle or memory test to sign in.
- Anything that can be done by swipe or drag also has a button.

## 10. Back-office panels

- Filament panels use the same colour tokens, set at runtime from theme settings, plus one small theme stylesheet for the side rail, table headers and stat tiles.
- Side rail: panel colour, white text, yellow marker with ink text on the current page.
- Tables: 25 rows by default, sticky header, saved filters, bulk actions with confirmation, CSV export (permission-gated). Personal data is masked in lists; opening a row shows it.
- Every destructive action asks for confirmation and states the effect: "Delete 3 offers? Members will no longer see them."
- Dashboards: 4 stats across, then 2 columns. No more than 6 widgets per page.
- Forms use sections with a short description. Long forms get a sticky save bar.
- Setup checklists (partner and union onboarding) follow the prototype: grouped tasks, why we need each one, about how long it takes, whether it blocks going live.

## 11. Screen inventory

**Joining:** Welcome and language · Phone number · Enter the code · Find your union · Prove membership · Choose what we send you · Your union is checking · Your union could not confirm you · You're in and member card.

**Member app:** Home · Card (member card, codes ready to show) · Wallet and history · Me · Airtime and data · Electricity and TV · Checkout · Pay by bank transfer · Checking your payment · Success and receipt · Receipt · Deals · Deal details and code · Online deal (link out) · Saved deals · Review a shop · Group buy list · Group buy details · Pickup pass · Messages · Conversation · Help centre · Help article · Contact us · My requests · Tell us about a deal that was not honoured · Programmes · Programme application · Choose what we send you · Security and devices · App PIN · Your data (download or delete) · Family members · Invite a co-worker · Language.

**Partner portal:** see [docs/PARTNERS.md](docs/PARTNERS.md) §8.

As built (M4): **Partner application** (public, the auth card and flow layouts): Apply · We cannot list this kind of business · Is your business already on :brand? · We've asked the account owner · Check your email and phone. **Partner portal** (Filament `partner` panel): Home with the setup checklist and Send for review · task pages (business details, owner, questions, training, documents, CAC, tax number, bank account) · Documents · Brands (list, add, edit with logo) · Locations (list, add, edit with weekly and holiday hours, import: upload, columns, check before saving; Download as CSV) · Team requests · Agreement. **Admin:** Partners (list, set up a partner, view with the checklist and staff actions, edit details) · Requirements (sets, set edit with requirements, History) · Agreements (versions, new version, view, publish) · Settings → Partners. No prototype screen exists for these; they follow the prototype's tokens and the Filament panel rules (§10). Checked in the S4.25 sweep at 360 and 1280 px, light and dark, under the CSP, and at 200% text for the apply, confirm and checklist screens.

**Union portal:** Overview · Members · Approvals · Member list imports · Deals for my members · Union services · Messages to members · Promo kit · Earnings and statements · Programmes · Group buys · Help · Settings.

**Admin:** Dashboard · Members · Organisations · Partners and onboarding queue · Offers · Reviews · Orders and payments · Ledger · Payouts · Group buys · Programmes · Broadcasts · Inbox · Helpdesk · Help centre · Site builder · Brand · Theme · Settings · Translations · Templates · Roles · Integrations · Feature flags · Audit log · System health · Backups.

## 12. Performance and size budgets

| Budget | Limit |
|---|---|
| JS per member app page (gzip) | 60 KB, including Livewire and Alpine |
| CSS (gzip) | 25 KB |
| Font | 0 KB by default. 40 KB for the Latin file when Inter is switched on. |
| Page weight, first visit, Home | 210 KB |
| Page weight, repeat visit, Home | 40 KB |
| Largest Contentful Paint, mid-range Android, slow 4G | 2.0 s |
| Interaction to Next Paint | 200 ms |
| Server response, cached page | 150 ms |
| Livewire round trip payload | 20 KB |

`composer check` checks bundle sizes. Lighthouse runs on Home, Deals and Checkout in the M10 performance pass and before each release.
