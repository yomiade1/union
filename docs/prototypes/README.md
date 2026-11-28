# Design prototypes

Two clickable prototypes of the product, built to choose a visual direction before M1 S1.12 (design tokens and components) starts.

| File | Direction |
|---|---|
| [direction-a-evolved.html](direction-a-evolved.html) | **A: Evolved.** The design in [DESIGN.md](../../DESIGN.md), corrected and completed. Same green and amber, same Inter, same five tabs. |
| [direction-b-passbook.html](direction-b-passbook.html) | **B: Passbook.** A different direction. Navy ink on warm paper, one yellow highlighter, system fonts, ruled lists, and the member card at the centre of the tab bar. |

## How to open

Double-click either file. Each one is a single HTML file with no network requests, no storage and sample data only. They work offline.

On a computer you see a phone frame with a list of screens on the left. On a phone the prototype fills the screen; use the small tab on the right edge to open the list.

The panel on the left has four checks:

- **Dark theme**: every token has a chosen dark value.
- **Large text**: sets text to 125% to check reflow.
- **Offline**: shows the offline banner on every screen.
- **Phone width**: 320, 360 or 412 px.

## What each prototype covers

| Area | Screens |
|---|---|
| Joining | Welcome and language, phone number (with a working error state), code, find your union, prove membership, choose what we send you, union is checking, union could not confirm you, you're in |
| Member app | Home, member card, wallet and history, me |
| Buying | Airtime and data, electricity and TV, checkout, pay by bank transfer, checking your payment, success, receipt |
| Deals and group buys | Deals list with filters, deal details and rotating code, online deal, saved deals, group buy list, group buy details, pickup pass |
| Messages and help | Messages, a conversation, help centre, article, contact us, my requests |
| Account | Programmes, message choices, security and devices, your data, invite a co-worker |
| States | Loading, empty, payment failed, offline, no permission, not found, our problem |
| Partner portal | Check a code (cashier, all three results), setup checklist |
| Union portal | Approvals queue |
| Admin | Dashboard |
| Design system | Tokens with live contrast checks, type, components. A second page lists what changed and why. |

Screens marked "new" in the list fill gaps in the DESIGN.md §11 screen inventory.

## What was fixed in both directions

The page "What changed and why" inside each prototype has the full list. The main ones:

- Control borders were 1.24:1 on white. A new `--line-strong` token gives every input, chip and option an edge of 3:1 or more.
- Hint text failed 4.5:1 on tinted backgrounds. It now passes on every surface.
- The focus ring vanished on dark panels. Focus has its own token and a halo.
- Success, warning and info borrowed brand colours. They now have their own tokens, so a theme change cannot break their meaning.
- Small buttons and icon buttons were 40 px. They are now 44 px, in line with the touch target rule.
- The smallest reading size is 14 px (was 13 px).
- Seven screens were missing: message choices while joining, union could not confirm you, bank transfer, saved deals, security and devices, pickup pass, and a way to report a shop that did not honour a deal.

Every text and control colour pair passes WCAG 2.2 AA in both directions and both themes (31 pairs each, checked by script).

## The decision

Pick A or B, or A with parts of B. The choice changes these docs:

| | A: Evolved | B: Passbook |
|---|---|---|
| DESIGN.md §2 tokens | Small changes: new tokens, 3 size changes | New palette, radii and font default |
| DESIGN.md §4 tab bar | No change | Home, Deals, Card, Wallet, Me |
| DESIGN.md §11 screens | Add the 7 new screens | Add the 7 new screens; group buys move under Deals |
| M1 S1.12 | Updated token defaults | Updated token defaults, `theme.font` defaults to `system` |
| Font budget | 40 KB as now | 0 KB |

Parts of B that work inside A without other changes: the member card on the centre tab, the saving shown on each bill tile, and system fonts as the default.

## Limits

These are static mock-ups. They show look, flow and copy. They are not production code: text is written in the files, not in lang keys, and the brand name is a constant at the top of the script. The real app uses the Blade components, settings and `brand()` helper set out in [AGENTS.md](../../AGENTS.md).

Not yet shown: the public site, email templates, the offer builder, the partner review workspace, and translated copy. All copy is English and follows [ui-copy.md](../../ui-copy.md).
