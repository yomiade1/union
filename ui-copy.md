# ui-copy.md

How we write every word people see: screens, emails, SMS, WhatsApp, help articles, errors and the public site. Based on content design practice as set out by Sarah Winters: start from the user's need, use the words people use, and cut everything else.

## 1. Who we write for

Many of our users read English as a second or third language. Many are on small screens, in a hurry, and wary of scams. Write so a 9-year-old could follow it. That respects experts too: everyone prefers plain language when they are busy.

Ask before writing anything:
1. Who is reading this, and what are they trying to do right now?
2. What is the least they need to know to do it?
3. What words would they use for it?

## 2. Rules

1. **Use short words and short sentences.** Aim for 15 words per sentence or fewer. One idea per sentence.
2. **Front-load.** Put the most important words first. "Your data was sent" not "We are pleased to let you know that your data was sent".
3. **Active voice.** "We sent you a code" not "A code has been sent".
4. **Talk to the reader.** "You" and "we". Never "the user", "the member" or "the customer" on screen.
5. **Be specific.** "You saved ₦320" not "Great savings!". "Takes about 2 minutes" not "Quick".
6. **No jargon.** No "KYC", "KYB", "OTP", "verify your identity", "authenticate", "transaction failed". Say what it means.
7. **No hype, no guilt.** No "Amazing!", "Oops!", "Uh-oh", "Don't miss out!" or exclamation marks in errors.
8. **Sentence case** everywhere, including buttons and headings. No ALL CAPS except the small step eyebrow, which is styled with CSS, not typed in caps.
9. **Numerals for numbers**: "3 days", "1 in 4". Spell out "one" only in fixed phrases ("one-time").
10. **Say what happens next.** After any action, tell people what to expect and when.
11. **Never type the brand name.** Write `:brand` in lang strings and `{{ brand.name }}` in templates. The owner sets the name in the admin panel and can change it at any time.

## 3. Voice

Warm, clear and steady, like a helpful union rep who knows their stuff. Proud of members, never preachy. We are on the member's side.

| Context | Tone |
|---|---|
| Saving money | Plain and specific. Let the number speak. |
| Errors | Calm, practical, no blame |
| Money problems, refunds | Reassuring and exact: amounts, dates, what we are doing |
| Hardship programmes | Respectful and private. No pity words. |
| Partners | Professional and direct. Business words are fine if partners use them ("payout", "invoice"). |
| Union leaders | Respectful, "Comrade" only where the union has set it as its greeting |

## 4. Word list

| Use | Don't use |
|---|---|
| sign in, sign out | log in, login, log out |
| create an account, join | register, sign up (as a noun) |
| code, 6-digit code | OTP, PIN (unless it is a PIN), token |
| check, confirm | verify, validate, authenticate |
| confirmed member, checked partner | verified member, verified partner |
| member | user, customer, subscriber |
| union, branch | organisation, tenant, local (unless the union uses it) |
| partner, shop, business | merchant, vendor, provider |
| deal | offer, discount (fine in partner portal) |
| money, pay, payment | funds, remittance, transaction |
| wallet balance | e-wallet, stored value, credits (fine in admin) |
| family member | dependant, beneficiary |
| collect, pickup pass | redeem (for group buys) |
| refund | reversal, chargeback |
| help, contact us | support ticket, raise a ticket |
| request (a help request) | ticket, case |
| advisor | representative, rep, operator |
| message | broadcast, notification (in member copy) |
| problem | issue, error (except "error code" in logs) |
| change | modify, update, edit (fine for "Edit" button) |
| delete | remove (unless it can be undone) |
| you can | you are able to |
| about | approximately |
| start, begin | commence, initiate |
| help, support | facilitate, empower |
| use | utilise, leverage |

Do not use: "simply", "just", "easy", "obviously". If it were easy, nobody would be reading the help.

## 5. Formats

| Thing | Format | Example |
|---|---|---|
| Money | ₦ with commas, no kobo unless needed | ₦1,680 · ₦78,500 · ₦0.50 |
| Saving | "You save" or "You saved" plus amount | You saved ₦320 |
| Percent | numeral and % | 15% off |
| Date | day, short month, year | 30 Oct 2026 |
| Date in sentences | add the weekday if it helps | Pickup is on Saturday 8 Nov |
| Time | 12-hour, lower case, no space | 9:41am · 12pm (midday) |
| Time range | "to" | 8am to 8pm |
| Relative time | for under 7 days | 2 hours ago · Yesterday |
| Phone | local format with spaces | 0803 412 7756 |
| Member ID | as issued, monospace in UI. The prefix is `brand('code')`. | YB-LA-208431 |
| Code to show in a shop | 6 numbers in 2 groups, monospace | 482 913 |
| Other codes | monospace, grouped. The prefix is `brand('code')`. | YB-7Q4K |
| Lists | bullets for 3 or more items. No full stops in short bullets. | |

Time zone is West Africa Time (WAT). Do not show "WAT" unless the person is outside Nigeria.

## 6. Patterns

### Buttons and links
- Start with a verb. Say what will happen: "Pay ₦1,680", "Join for ₦78,500", "Send code", "Approve member".
- Never "Submit", "OK", "Click here", "Learn more" (say what they will learn: "How group buys work").
- The primary button on a form repeats the goal: page "What's your phone number?" → button "Send code".

### Headings
- Screen titles are the question or the task: "Which union are you in?", "Confirm you're a member", "Checkout".
- No headings ending in a colon. No questions in section headings within a page.

### Form fields
- Label: a noun or short question. Hint: only if people get it wrong without one.
- Mark optional fields "(optional)". Do not mark required ones.
- Ask one thing per field. Use the format people know (local phone format, not +234 only).

### Error messages
Say what went wrong and how to fix it. Put the message next to the field and in a summary at the top.

| Situation | Write | Not |
|---|---|---|
| Empty field | Enter your phone number | This field is required |
| Wrong format | Enter a phone number like 0803 412 7756 | Invalid phone number |
| Wrong code | That code is not right. Check the text message and try again. | OTP verification failed |
| Code expired | That code has expired. We can send you a new one. [Send new code] | Token expired |
| Too many tries | You've tried too many times. Wait 10 minutes, then try again. | Rate limit exceeded |
| Payment failed | Your payment did not go through. You have not been charged. Try again or choose another way to pay. | Transaction failed (code 51) |
| Payment unclear | We're checking your payment. This can take up to 10 minutes. We'll send you a message when it's done. Do not pay again. | Pending |
| Server problem | Something went wrong on our side. Try again in a few minutes. If it keeps happening, contact us. | 500 Internal Server Error |
| No permission | You cannot do this. Ask your union admin if you think you should be able to. | 403 Forbidden |
| Not found | We cannot find that page. It may have moved. [Go to home] | 404 |

### Empty states
One line on what is missing, one action. "You have not saved any deals yet. [Browse deals]"

### Confirmations (before)
Say what will happen and whether it can be undone. "Cancel your group buy order? We'll refund ₦78,500 to your bank account within 5 working days." Buttons: "Cancel order" / "Keep order".

### Success (after)
Say what happened, then what happens next. "Data sent! 3.5GB is now on 0803 412 7756." Allowed: one exclamation mark on success screens only.

### Waiting and status
Give a time if we know it. "Your union usually checks this within 24 hours. We'll text you when it's done."

### Notifications, SMS and WhatsApp
- SMS: under 160 characters. Start with the brand name (`{{ brand.name }}`). Avoid links unless the person expects one.
- Every SMS that contains a code ends with: "We will never call to ask for this code."
- WhatsApp: short lines, numbered choices, one question at a time.
- Push and in-app: title under 40 characters, body under 100.

### Email
- Subject says the point: "Your data receipt: ₦1,680", "Action needed: upload your CAC certificate".
- First line repeats the point. One main action button. Plain-text version always included.
- Footer: why they got it, how to change preferences (not on transactional emails), the platform address.

## 7. Safety and trust copy

Show these where they fit:
- "We will never ask for your bank PIN, card PIN or password."
- "Only you and your union can see this." (verification screens)
- "Payments are handled by a licensed payment partner." (checkout)
- "If something looks wrong, contact us before you pay."

## 8. Languages

Locales: English (`en`, Nigerian English spelling, British base: "organisation", "centre", "cheque"), Nigerian Pidgin (`pcm`), Hausa (`ha`), Yorùbá (`yo`), Igbo (`ig`).
- Write English first, in this style, then translate. Translators get the key, the English, a screenshot and a note on where it appears.
- Use professional translators who are native speakers. Review with members from each language group before launch.
- Avoid idioms, puns and slang in English source so they translate cleanly.
- Do not machine-translate legal, money or safety text.
- Keep tone marks and special letters (ẹ, ọ, ṣ, ɓ, ɗ, ƙ, ƴ, ị, ụ, ṅ). Never strip them.
- Allow 40% more space for translated text. Never put text in images.

## 9. Key strings

Lang keys are `module.screen.element`. The English below is the source of truth. Admins can override strings in Settings → Translations. `:brand` is filled in for every string from the brand settings; you never pass it yourself.

### Joining (`members.*`)
| Key | English |
|---|---|
| `members.welcome.title` | Union members save more, every day. |
| `members.welcome.body` | Cheaper airtime, medicine, food and transport. Free for members of partner unions. |
| `members.welcome.language` | Choose your language |
| `members.welcome.fact_bills` | Airtime, data and bills for less |
| `members.welcome.fact_deals` | Deals at shops near you |
| `members.welcome.fact_group` | Buy together, pay less |
| `members.welcome.change_language` | Change language |
| `members.welcome.start` | Get started |
| `members.welcome.have_account` | I already have an account |
| `members.union.title` | Which union are you in? |
| `members.union.search` | Search for your union |
| `members.union.missing` | My union is not here |
| `members.union.missing_body` | Tell us and we'll get in touch with them |
| `members.union.find` | Find |
| `members.union.results` | Unions that match (for screen readers) |
| `members.union.choose` | This is my union |
| `members.union.none` | We cannot find a union called “:query”. Check the spelling, or tell us about it below. |
| `members.union.meta` | :state · :count branches (1: ":state · 1 branch"); `members.union.national` "National" when the union has no state |
| `members.union.change` | Change union |
| `members.union.branch` | Your branch |
| `members.union.branch_choose` | Choose a branch |
| `members.union.continue` | Continue |
| `members.union.missing_name` | Union name |
| `members.union.missing_send` | Tell us |
| `members.union.missing_thanks` | Thanks. We'll get in touch with them. |
| `members.union.errors.pick` | Choose your union from the list |
| `members.union.errors.branch` | Choose your branch |
| `members.union.errors.missing_name` | Enter the name of your union |
| `members.verify.title` | Confirm you're a member |
| `members.verify.body` | :union checks this against its member list. |
| `members.verify.how` | How to confirm (for screen readers: the two links) |
| `members.verify.by_staff_no` | Staff number |
| `members.verify.by_payslip` | Payslip photo |
| `members.verify.first_name` | First name |
| `members.verify.surname` | Surname |
| `members.verify.surname_hint` | As your employer spells it |
| `members.verify.staff_no` | Staff or IPPIS number |
| `members.verify.staff_no_hint` | It is on your payslip |
| `members.verify.staff_no_again` | Type it again. We do not show it here. |
| `members.verify.payslip` | Take a photo of your payslip |
| `members.verify.payslip_hint` | It must show your union dues. You can cover your pay. |
| `members.verify.payslip_choose` | Take photo or choose file |
| `members.verify.payslip_chosen` | Photo chosen: :name (shown with JavaScript after a file is chosen) |
| `members.verify.payslip_consent` | I agree that my union and :brand can see this photo to check I'm a member. |
| `members.verify.payslip_kept` | We delete the photo :days days after your union decides. |
| `members.verify.payslip_time` | Your union usually checks a photo within 24 hours. |
| `members.verify.private` | Only you and your union can see this. |
| `members.verify.button` | Send to my union |
| `members.verify.errors.first_name` | Enter your first name |
| `members.verify.errors.surname` | Enter your surname |
| `members.verify.errors.staff_no` | Enter your staff or IPPIS number |
| `members.verify.errors.payslip` | Choose a photo of your payslip |
| `members.verify.errors.consent` | Tick the box to say we can show the photo to your union |
| `members.verify.refused.too_many_tries` | You've tried a lot of times today. Try again tomorrow, or send a payslip photo. |
| `members.verify.refused.union_not_open` | This union is not taking new members here yet. Choose your union again. |
| `members.verify.refused.payslip_off` | Your union does not take payslip photos. Use your staff number. |
| `members.verify.payslip_refused.not_image` | Send a photo (JPG, PNG or WebP). Other files cannot be checked. |
| `members.verify.payslip_refused.too_large` | The photo is bigger than :mb MB. Take it again a bit further away. |
| `members.verify.payslip_refused.too_small` | The photo is too small to read. Take it again closer up. |
| `members.verify.payslip_refused.unreadable` | We cannot read this photo. Take it again. |
| `members.consent.title` | Choose what we send you |
| `members.consent.body` | Tick what you want. You can change this at any time. |
| `members.consent.legend` | Messages you can choose (for screen readers) |
| `members.consent.deals` | New deals and group buys (sub-line `deals_sub` "About 2 messages a week") |
| `members.consent.union_news` | News from your union (sub-line `union_news_sub` "Sent by :union") |
| `members.consent.programmes` | Programmes you can apply for (sub-line `programmes_sub` "Such as scholarships") |
| `members.consent.always` | We always send messages about your payments and account. |
| `members.consent.button` | Save and continue |
| `members.consent.skip` | Skip for now |
| `members.pending.title` | Your union is checking |
| `members.pending.body` | This usually takes less than 24 hours. We'll text you when it's done. |
| `members.pending.step_phone` | Phone number confirmed (meta: `members.when.today` "Today, :time" or `members.when.date` ":date, :time", Lagos time) |
| `members.pending.step_sent` | Details sent to your union |
| `members.pending.step_list` | :union checks its member list (a payslip: `step_photo` ":union checks your payslip photo") |
| `members.pending.usually` | Usually less than 24 hours |
| `members.pending.step_card` | Your member card is ready |
| `members.pending.while_title` | While you wait |
| `members.pending.while` | You can look at deals now. You can use them once your union confirms you. |
| `members.pending.wrong` | Sent the wrong details? |
| `members.pending.change` | Change what you sent |
| `members.pending.deals` | Look at deals |
| `members.verified.title` | You're in, :name! (no name: `title_anon` "You're in!"; page title `short_title` "You're in") |
| `members.verified.body` | :union confirmed you. Here's your member card. |
| `members.verified.offline` | Your card works without data. Find it under Card at any time. |
| `members.verified.button` | Start saving |
| `members.rejected.title` | Your union could not confirm you |
| `members.rejected.body` | Reason: :reason. |
| `members.rejected.reasons.no_match` | your details do not match your union's member list |
| `members.rejected.reasons.not_on_list` | your union cannot find you on its member list |
| `members.rejected.reasons.details_mismatch` | your details do not match your union's records |
| `members.rejected.reasons.payslip_unclear` | your union could not read your payslip photo |
| `members.rejected.reasons.not_member` | your union says you are no longer a member |
| `members.rejected.reasons.recheck_expired` | your union could not confirm you're still a member |
| `members.rejected.note` | Your union says: :note |
| `members.rejected.what` | What you can do |
| `members.rejected.try_again` | Check the number on your payslip and try again. |
| `members.rejected.send_photo` | Send a payslip photo. A person at your union will check it. (only while payslips are on) |
| `members.rejected.ask_branch` | Ask your branch secretary to add you to the member list. |
| `members.rejected.retry` | Try again with different details |
| `members.rejected.contact` | Contact us |
| `members.rejected.not_charged` | You have not been charged. Joining is free. |
| `members.contact.title` | Contact us |
| `members.contact.phone`, `.whatsapp`, `.email` | Call us, WhatsApp, Email |
| `members.contact.none` | Contact details are coming soon. |
| `members.card.title` | Your card |
| `members.card.confirmed` | Confirmed member |
| `members.card.member_id`, `.valid_until` | Member ID, Valid until |
| `members.card.offline` | Your card works without data. |
| `members.card.show` | Show this when a shop or your union asks for your member card. |
| `members.card.ready` | Ready to show |
| `members.card.ready_body` | Codes for the deals you saved. Open one at the till. |
| `members.card.ready_empty` | Deals you save show here, ready to open at the till. |
| `members.card.retired` | Retired member |
| `members.card.no_end` | No end date |
| `members.card.qr_label` | Member QR code |
| `members.card.recheck` | Your union checks your membership again each year. Next check: :date. |
| `members.card.rechecking` | Your union is checking your membership again. Your card still works. (info banner on the Card tab while a re-check is open; Home in S3.17) |
| `members.sms.recheck_due` | :brand: :union is checking your membership again. Your card still works. Open the app if they ask for a payslip photo. |
| `members.sms.lapsed` | :brand: :union could not confirm you're still a member, so your card has stopped. Open the app to confirm again. |
| `members.card.saved_at` | Saved :date. Open the app with data to update it. |
| `members.card.see_progress` | See where your union is |
| `members.card.rejected`, `.see_why` | Your union could not confirm you, so there is no card yet. · See why and what to do |
| `members.card.lapsed`, `.confirm_again` | Your card has stopped. Confirm you're still a member to use it again. · Confirm you're still a member |
| `members.card.join` | Join your union |
| `members.union.nav.approvals` | Approvals |
| `members.union.nav.members` | Members |
| `members.union.members.columns.*` | Name · Member ID · Branch · Status · Confirmed · Next check |
| `members.union.members.empty` | No one has joined yet |
| `members.status.*` | Waiting · Confirmed · Not confirmed · Lapsed · Retired (pending, verified, rejected, lapsed, retired) |
| `members.union.stats.heading` | Members |
| `members.union.stats.confirmed` | Confirmed members |
| `members.union.stats.waiting` | Waiting for you (description `waiting_open` "Open Approvals", a link, for a person who decides) |
| `members.union.stats.joined_this_month` | Joined this month |
| `members.union.stats.matched` | Matched your list on their own |
| `members.approvals.title` | Approvals |
| `members.approvals.waiting` | :count people are waiting. (1: ":count person is waiting.") |
| `members.approvals.matched` | :count matched your list and joined on their own. |
| `members.approvals.private` | Only you and other admins of your union can see these details. Payslip photos are deleted :days days after you decide. |
| `members.approvals.empty` | Nobody is waiting for you. |
| `members.approvals.columns.*` | Name, Staff number, Branch, Sent, Why it needs you, Waiting |
| `members.approvals.method.list_match`, `.payslip` | Staff number, Payslip photo (`.recheck` "Yearly check", `.manual` "Added by your union") |
| `members.approvals.reasons.surname` | Surname spelt “:list” on list (surname_close and surname_mismatch) |
| `members.approvals.reasons.*` | First name differs; Branch on list: :branch; Number not on list; No member list yet; Number used by another member; Retired on list; Photo to check; Yearly check; Not on your new list (filter labels: `surname_close` "Surname spelt a little differently", `surname_mismatch` "Surname differs", `branch_any` "Branch differs") |
| `members.approvals.approve_selected`, `.reject_selected`, `.review` | Approve selected, Reject selected, Review |
| `members.approvals.approve_confirm` | Approve :count people? We'll text each of them. (1: "Approve :count person? We'll text them.") |
| `members.approvals.reject_heading` | Reject :count people? (1: "Reject :count person?") |
| `members.approvals.reject_body` | We text each person the reason. They can try again with different details. |
| `members.approvals.reason` | Reason |
| `members.approvals.reject_reasons.*` | Not on our member list, Details do not match, Payslip photo is not clear, No longer a member |
| `members.approvals.note` | Note to the person (optional) |
| `members.approvals.reject_button` | Reject :count people (1: "Reject :count person") |
| `members.approvals.keep_waiting` | Keep waiting |
| `members.approvals.too_many` | Choose :max people or fewer at a time. |
| `members.approvals.approved` | :count members approved. We have sent each of them a text. (1: ":count member approved. We have sent them a text.") |
| `members.approvals.rejected` | :count people rejected. We have sent each of them a text. (1: ":count person rejected. We have sent them a text.") |
| `members.approvals.skipped` | :count could not be changed. Open them to see why. |
| `members.approvals.approve`, `.approve_one`, `.approve_retired`, `.reject` | Approve; Approve this person? We'll text them.; Approve as retired; Reject |
| `members.approvals.decided_already` | Someone has already decided this. |
| `members.approvals.number_in_use` | Another member already uses this staff number. |
| `members.approvals.typed` | Staff number they typed |
| `members.approvals.compare` | What they sent next to your list (columns `they_sent` "What they sent", `your_list` "Your list"; `same` "Same") |
| `members.approvals.payslip_alt` | Payslip photo from :name |
| `members.home.hello` | Hello, :name |
| `members.home.hello_anon` | Hello |
| `members.home.empty` | Your savings show here once you start using deals. (not shown since S3.17: Home shows the savings record) |
| `members.tabs.home`, `.deals`, `.card`, `.wallet`, `.me` | Home, Deals, Card, Wallet, Me |
| `members.deals.title` | Deals |
| `members.deals.empty` | Deals for your union show here soon. |
| `members.card.empty` | Your member card shows here once your union confirms you. |
| `members.wallet.title` | Wallet |
| `members.wallet.empty` | Your wallet balance and history show here. |
| `members.me.settings` | Settings |
| `members.me.language` | Language |
| `members.me.appearance` | Appearance |
| `members.me.theme.auto`, `.light`, `.dark` | Match my phone, Light, Dark |
| `members.me.theme.save` | Save appearance |
| `members.me.sign_out` | Sign out |
| `identity.devices.count` | Signed in on :count devices (1: "Signed in on 1 device") |
| `core.offline.title` | You're offline |
| `core.offline.body` | Check your data or Wi-Fi, then try again. |
| `members.home.saved_month` | You saved this month |
| `members.home.saved_total` | :amount saved since you joined |
| `members.home.pending`, `.pending_link` | Your union is checking your details.; See where it is (standing card on Home, S3.17) |
| `members.home.rejected`, `.rejected_link` | Your union could not confirm you.; See what you can do |
| `members.home.lapsed`, `.lapsed_link` | Your card has stopped.; Confirm you're still a member |
| `members.home.chart_caption` | Money saved by month (table columns `chart_month` "Month", `chart_saved` "Saved") |
| `members.home.wallet` | Wallet balance :amount |
| `members.home.history` | See history |
| `members.me.account` | Your account (Me heading when there is no name) |
| `members.me.card` | Member card (Me row for a confirmed member, meta the member ID) |
| `members.status.badge.verified`, `.retired`, `.pending`, `.rejected`, `.lapsed` | Confirmed member, Retired member, Waiting for your union, Not confirmed, Card stopped (Me badge) |
| `core.ui.chart.label`, `.value` | Label, Value (default `x-ui.bar-chart` table headings) |
| `members.home.pay_less` | Pay less for |
| `members.family.title` | Family members |
| `members.family.body` | Add up to :max people. They can use deals and buy at member prices. They cannot see your wallet or history. |
| `members.family.add` | Add a family member |
| `members.family.meta` | :count of :max added (Me row) |
| `members.family.off` | Your union has not turned on family members. |
| `members.family.list` | People you added |
| `members.family.row_meta` | :relation · :status |
| `members.family.status.invited`, `.active` | Invited · Not signed in yet; Can use deals |
| `members.family.relations.spouse`, `.child`, `.parent`, `.other` | Husband or wife, Child, Parent, Other family |
| `members.family.remove`, `.remove_named` | Remove; Remove :name |
| `members.family.remove_title`, `.remove_body`, `.keep` | Remove :name?; They can no longer use member deals. You can add them again later.; Keep |
| `members.family.removed` | :name can no longer use member deals. (toast) |
| `members.family.what` | What family members can and cannot do (`can_title` "They can", `cannot_title` "They cannot") |
| `members.family.can.deals`, `.prices` | Use deals at shops; Buy airtime, data and bills at member prices |
| `members.family.cannot.card`, `.wallet`, `.messages` | See your member card; See your wallet or history; See your messages or settings |
| `members.family.add_title` | Add someone |
| `members.family.name`, `.phone`, `.phone_hint`, `.relation` | Their name; Their phone number; Like 0803 412 7756; They are your |
| `members.family.added` | We texted :name to say you added them. (toast) |
| `members.family.limit` | You have added :max family members. Remove one to add someone else. (1: "family member") |
| `members.family.trust` | We text them to say you added them. We never show them your details. |
| `members.family.errors.name`, `.name_long`, `.relation` | Enter their name; Name must be 80 characters or fewer; Choose who they are to you |
| `members.family.refused.family_off` | Your union has not turned on family members. |
| `members.family.refused.limit_reached` | You have added as many family members as your union allows. Remove one to add someone else. |
| `members.family.refused.own_phone` | You cannot add your own phone number. |
| `members.family.refused.phone_is_member` | This number belongs to a member. They can use deals with their own card. |
| `members.family.refused.phone_taken` | This number is already a family member of someone else. (never says whose) |
| `members.family.refused.too_many_adds` | You've tried to add a lot of family members today. Try again tomorrow. (refused tries count too; M3 close review) |
| `members.card.family` | The member card belongs to :name, who added you. You can use deals with your own phone. (`family_anon` without a name; link `family_deals` "Look at deals") |
| `members.status.badge.family` | Family member (Me badge) |
| `members.sms.family_invited` | :brand: :name added you as a family member. Sign in at :host with this number to use member deals. |
| `members.sms.family_removed` | :brand: :name removed you as a family member. You can no longer use member deals here. |
| `members.settings.members_family_max` | Family members a member may add (0 turns family members off) |
| `members.invite.title` | You both get :amount |
| `members.delete.title` | Delete your account? (sheet on Your data and the page without JavaScript) |
| `members.delete.body` | You will lose your member card, saved deals and wallet balance. This cannot be undone. |
| `members.delete.family` | Your family members will no longer be able to use member deals. (only when the member has family members) |
| `members.delete.confirm`, `.keep` | Delete account (danger); Keep account (outline) |
| `members.delete.done` | Your account will be deleted within 30 days. (toast on Welcome) |
| `members.sms.inactive_warning` | :brand: you have not used your account for a long time. Sign in within 30 days or we will delete it. |
| `members.install.title` | Add :brand to your home screen |
| `members.install.body` | It opens faster, and your member card works without data. |

### Buying (`commerce.*`)
| Key | English |
|---|---|
| `commerce.checkout.title` | Checkout |
| `commerce.checkout.you_pay` | You pay |
| `commerce.checkout.you_save` | You save :amount |
| `commerce.checkout.how` | How do you want to pay? |
| `commerce.checkout.pay` | Pay :amount |
| `commerce.checkout.partner_note` | Payments are handled by a licensed payment partner. |
| `commerce.success.data` | Data sent! |
| `commerce.success.saved` | You saved :amount on this order |
| `commerce.success.share` | Share receipt on WhatsApp |
| `commerce.pending.title` | We're checking your payment |
| `commerce.pending.body` | This can take up to 10 minutes. Do not pay again. We'll send you a message when it's done. |
| `commerce.checkout.fees_none` | None |
| `commerce.checkout.use_wallet` | Use my wallet balance of :amount |
| `commerce.checkout.look_wrong` | If something looks wrong, contact us before you pay. |
| `commerce.transfer.title` | Send :amount to this account |
| `commerce.transfer.body` | Use your bank app or USSD. Send the exact amount. |
| `commerce.transfer.closes` | This account closes in :time |
| `commerce.transfer.auto` | We'll see your transfer on our own. Most take under 1 minute. |
| `commerce.transfer.sent` | I have sent the money |
| `commerce.failed.title` | Your payment did not go through |
| `commerce.failed.body` | You have not been charged. Try again or choose another way to pay. |
| `commerce.wallet.note` | Spend your balance on anything in the app. You cannot take it out as cash. |
| `commerce.bills.meter_check` | Check this is your meter before you pay. |

### Deals and group buys (`offers.*`, `groupbuys.*`)
| Key | English |
|---|---|
| `offers.coupon.show` | Show this at the till |
| `offers.coupon.new_code_in` | New code in :time |
| `offers.coupon.used` | Used on :date at :place |
| `offers.coupon.open` | Show my code |
| `offers.partner.checked` | Checked partner |
| `offers.saved.done` | Saved. Find it under Me, then Saved deals. |
| `offers.saved.empty` | You have not saved any deals yet. |
| `offers.online.leaving` | You are leaving :brand |
| `offers.online.leaving_body` | The shop takes your payment, not us. If something looks wrong, contact us before you pay. |
| `offers.report.link` | Tell us if this shop did not give the deal |
| `offers.report.title` | Tell us what went wrong |
| `offers.report.sent` | Thanks. We've got your report. |
| `offers.review.title` | How was :partner? |
| `offers.review.sent` | Thanks. We check each review before it shows. |
| `groupbuys.joined` | :count of :target joined |
| `groupbuys.closes_in` | Closes in :time |
| `groupbuys.refund_promise` | Full refund if we do not reach :target |
| `groupbuys.join` | Join for :amount |
| `groupbuys.missed.title` | This group buy did not reach its target |
| `groupbuys.missed.body` | We have refunded :amount. It should reach your account by :date. |
| `groupbuys.more_needed` | :count more needed |
| `groupbuys.tier.now` | Price now: :amount |
| `groupbuys.tier.next` | :count more people and everyone pays :amount |
| `groupbuys.tier.back` | If the price drops after you pay, we add the difference to your wallet. |
| `groupbuys.pickup.title` | Your pickup pass |
| `groupbuys.pickup.body` | Show this at the union office when you collect. |

### Organisations (`orgs.*`)
| Key | English |
|---|---|
| `orgs.apply.title` | Bring :brand to your union |
| `orgs.apply.body` | Tell us about your union. It takes about 3 minutes. We'll reply by email within :days working days. |
| `orgs.apply.can_act` | I can act for this union |
| `orgs.apply.button` | Send application |
| `orgs.apply.sent_title` | Application sent |
| `orgs.apply.sent` | Thanks. We've got your application. We'll reply by email within :days working days. |
| `orgs.apply.errors.name` | Enter the union name |
| `orgs.apply.errors.state` | Choose a state |
| `orgs.apply.errors.contact_email_format` | Enter an email address like name@example.com |
| `orgs.apply.errors.can_act` | Tick the box to say you can act for this union |
| `orgs.applications.approve_effect` | We add the union, and email :contact an invitation to be its union admin. The union stays in set-up until they accept the union agreement. |
| `orgs.applications.reject_effect` | We email the contact with your reason. This cannot be undone. |
| `orgs.errors.email_other_account` | This email is already used by another kind of account. |
| `orgs.members.invite` | Invite admin |
| `orgs.members.invite_send` | Send invitation (the invite form's button; `identity.staff.invite_send` on the staff list) |
| `orgs.agreement.title` | Accept the union agreement |
| `orgs.agreement.placeholder` | The full union agreement is still being written. We'll send it to you before your members can join. By accepting, you agree to work with us on the terms we discussed. |
| `orgs.agreement.name` | Type your full name to sign |
| `orgs.agreement.confirm` | I accept the union agreement for :union |
| `orgs.agreement.button` | Accept and continue |
| `orgs.agreement.waiting` | An admin of :union needs to accept the agreement first. |
| `orgs.union.dashboard.empty_members` | Your dashboard fills up as members join. |

The rest of the form labels, hints and errors, and the review screen copy, are in `modules/Orgs/lang/en/orgs.php` (`orgs.apply.*`, `orgs.applications.*`, `orgs.mail.*`).

### Partners (`partners.*`)
| Key | English |
|---|---|
| `partners.module.label` | Partners |
| `partners.terms.partner_type.*` | Local business, Chain, National brand, Online only, Regulated business, Group buy supplier |
| `partners.terms.partner_category.*` | Pharmacy, Groceries and food, Restaurants, Transport, Phone and data, Health insurance (HMO), Insurance, Schools and education, Clothing, Electronics, Banking, Lending, Betting, Alcohol, Other |
| `partners.errors.other_account_type` | This email is already used by another kind of account. |
| `partners.mail.email_in_use.*` (M4 close review: the apply form answers a taken email like a new one and emails the address instead) | Subject "Someone used your email to apply as a partner on :brand". Partner account: "Someone used this email to apply as a partner on :brand. You already have a partner account with it, so we did not make another. Sign in to carry on." [Sign in]. Other accounts: "… This email cannot be used to apply, so we did not make an account. To apply, use a different email." Both end "If this was not you, you can ignore this email. Nothing has changed on your account." |
| `partners.home.title` | Home |
| `partners.home.empty` | Your setup checklist will show here. |
| `partners.portal.tenant_label` | Business |
| `partners.permissions.*` | see partners, add and change partners, review partner applications, change partner requirements, waive a partner requirement, see partner identity checks, write partner agreements, change partner settings, use the partner portal, change the business details, add and change brands, add and change locations, sign the partner agreement, change the bank account, add and remove team members |
| `partners.apply.title` | Offer deals to union members |
| `partners.apply.body` | Reach confirmed workers near your business. It's free to apply and takes about 3 minutes. |
| `partners.apply.*` (form) | Your business, About you, Business name, Type of business, Main category, State, Choose one, Number of shops or branches, Your name, Your phone number ("We'll text you a code to check it."), Email address ("We'll email you a code to check it."), Create a password ("At least 10 characters, with letters and numbers."), Create my account, "Already applied? Sign in" |
| `partners.apply.errors.*` | Enter your business name · Business name must be :max characters or fewer · Choose the type of business · Choose a main category · Choose a state · Enter how many shops or branches you have, from 1 to :max · Enter your name · Your name must be :max characters or fewer · Enter a phone number like 0803 412 7756 · Enter an email address like name@example.com · You already have an account with this email. Sign in instead. · Your password needs at least 10 characters · Your password needs letters and numbers · This password has appeared in a data leak. Choose a different one. |
| `partners.apply.not_eligible_title` | We cannot list this kind of business |
| `partners.apply.not_eligible_body` | We do not list :category businesses on :brand. This keeps members safe. If you think we got this wrong, contact us. |
| `partners.apply.back` | Back to the form |
| `partners.confirm.title` | Check your email and phone |
| `partners.confirm.lead` | We do this once, so we know we can reach you. |
| `partners.confirm.*` | Email, We sent a :length-digit code to :email., Check email code, Email confirmed, Phone, We sent a :length-digit code to :phone., Check phone code, Phone confirmed, :length-digit code, Send a new code, We sent a new code to your email., We sent a new code to your phone. |
| `identity.email_code.subject` | Your :brand code |
| `identity.email_code.line` | Your code is :value. It expires in :minutes minutes. We will never call to ask for this code. |
| `identity.codes.failed.no_code_email`, `.wrong_email` | We do not have a code for this email. Send a new code. · That code is not right. Check the email and try again. |
| `identity.codes.refused.daily_cap_email` | You've asked for a lot of codes today. Try again tomorrow, or contact us. |
| `partners.mail.received.*` | New partner application: :name · :name (:type, :state) has applied to offer deals. |
| `partners.duplicates.title` | Is your business already on :brand? |
| `partners.duplicates.*` | We found a business that looks like yours. (several: We found businesses that look like yours.) · Join your team's account ("We'll ask the account owner to add you.") · This is a different business · Choose the business you work for |
| `partners.duplicates.asked_title` | We've asked the account owner |
| `partners.duplicates.asked_body` | We've asked the owner of :name to add you. We'll email you when they answer. |
| `partners.duplicates.asked_body_unnamed` (M4 close review) | We've asked the owner of that business to add you. We'll email you when they answer. |
| `partners.duplicates.phone_only` (M4 close review) | This phone is already linked to a business on :brand. We'll ask its owner. |
| `partners.nin.errors.used` (M4 close review) | You have already checked a NIN for this task. Contact us if you need to check another one. |
| `partners.task.errors.owner_name_locked` (M4 close review) | The owner's name is fixed once their NIN is checked. Contact us to change it. |
| `partners.waive.reset` / `.reset_title` / `.reset_hint` / `.reset_done` (admin, M4 close review) | Allow another check · Allow another check: :task · The partner can then check a NIN again and change the owner's name. The earlier check stays in the list. · The partner can check again. |
| `partners.flags.checks_not_found` (admin) | Several checks found nothing |
| `partners.team_requests.*` | Team requests · Name, Email, Asked on, Status · Waiting, Expired · Add to team ("Add :name to your team", Role) · Decline ("Decline :name", "We'll email them to say you did not add them.", Note to them (optional)) · :name added. We emailed them how to sign in. · Request from :name declined · This request can no longer be answered. |
| `partners.team_requests.empty` | No one has asked to join your team. |
| `partners.mail.access_requested.*` | Someone asked to join :partner · :name (:email) asked to join your team at :partner. · See team requests |
| `partners.mail.access_declined.*` | Your request to join :partner · The owner of :partner did not add you to their team. · Their note: :note · If you think this is a mistake, contact the business directly. |
| `partners.mail.invited.*` | You have been added to :partner · You can now use the partner portal for :partner. · Set your password · Sign in to the partner portal · After that, sign in at :url |
| `partners.requirements.groups.*` | Your business, Proof, Getting paid, Brand and locations, Your first deal, Your team, Agreement |
| `partners.requirements.types.*` | Business details, Question, Training, Document, Identity check, Bank account, Brand, Locations, Agreement |
| `partners.requirements.defaults.*` | Business details ("We filled these in from your CAC number. Check they are right.") · Business owner or director ("So we know who is responsible for the account.") · Tax number (TIN) ("We check it against your legal name. It takes a few seconds.") · CAC registration ("We look up your RC or BN number, so you do not need to upload your certificate.") · Logo and description ("Members see these on your deals.") · Locations and opening hours ("Members use these to find you.") · Partner agreement ("A short summary first, then the full terms. You type your name to sign.") · Business licence ("Regulated businesses must show a current licence.") · Bank account ("We pay you into this account. We check the name matches your business.") · Supply capacity ("How much you can supply each month, so we set fair group buy targets.") |
| `partners.requirements.errors.*` | Enter a name of up to 120 characters · A requirement set with this name already exists · The description must be 500 characters or fewer · Enter a priority from 0 to 10,000 · Choose partner types, tiers, categories and states from the lists · Use lower-case letters, numbers and underscores, starting with a letter (up to 60) · This set already has a requirement with this key · The key cannot change. Retire this requirement and add a new one. · The type cannot change. Retire this requirement and add a new one. · Enter the minutes it takes, from 1 to :max · Each label must be :max characters or fewer · Each reason must be :max characters or fewer · Use lower-case letters, numbers, dots and underscores for the help key · Enter a sort order from 0 to 10,000 · Check the settings for this :type requirement |
| `partners.admin.requirements.*` | Requirements · Requirement sets · New requirement set · Applies to · Everyone · Tick who this set is for. Leave a list empty to include everyone. · Higher numbers win when two sets ask for the same thing. · Partners are asked for this set only while it is active. · Add requirement · Needed to go live · Optional · English is needed. Other languages show English until you fill them in. · Leave empty to use the built-in wording shown. · Retire :label? New partners will not be asked for it. Partners who already sent it keep what they sent. · Retired · Every change makes a new version. Newest first. · Version :version · Changed by :name on :date |
| `partners.requirement_status.*` | To do · Sent · Done · Needs changes · Expired · Not needed |
| `partners.review.*` | Finish this task first: :tasks. / Finish these :count tasks first: :tasks. · Your application has already been sent. You can change it again if we ask for changes. · Send this task first, then ask for an early review. · Thanks. We'll review your application within :days working days. |
| `partners.mail.requirement_added.*` | Something new is needed for :partner · To keep :partner live, we now need: · Please add it in the partner portal by :date. |
| `partners.mail.agreement_updated.*` (S4.22) | Our partner agreement is changing on :date · Version :version of the partner agreement starts on :date. What changed: · Sign the new version in the partner portal before :date to keep your deals running. · Open the partner portal |
| `partners.mail.submitted.subject` | :partner: application sent for review |
| `partners.checklist.*` | Setup progress · About :minutes minutes left · About :minutes minutes · Needed to go live · Optional · Needed by :date · Our team filled this in. Check it is right. · (done) / (to do) · Start · Change · Not available yet · Send for review · :count tasks are still needed: :tasks. · Every needed task is done. Send your application when you are ready. · You can send once every needed task is done. We review within :days working days. · Ask the owner of this account to send it for review. · Need a hand? · Talk to the partner team. · Email :email · Application sent for review |
| `partners.review.due` | We'll review this by :date. |
| `partners.task.*` | Back to your checklist · Saved · :field saved · Save · Your application has been sent, so you cannot change this now. · Change on the CAC task · Change on the tax number task · Not added yet · Your answer · Up to :max characters. :count used. · Yes · No · Choose one · Read: :title · (opens in a new tab) · I have read this |
| `partners.task.fields.*` | Legal name · Business name members see · Website (optional) · Full name of the owner or director · Their role · CAC number · Tax number (TIN) |
| `partners.task.roles.*` | Owner · Director · Partner · Manager |
| `partners.task.errors.*` | Enter the legal name, from 2 to 200 characters · Enter the name members see, from 2 to 150 characters · Enter a web address that starts with https:// · Enter their full name, from 2 to 150 characters · Choose their role from the list · Enter an answer of up to :max characters · Choose an answer from the list |
| `partners.documents.*` | Choose a file · :types, up to :mb MB. (for example "PDF, JPG or PNG, up to 10 MB.") · Expiry date ("The date printed on the document.") · Upload · Upload a new file · On file · Uploaded :date · Expires :date · Download · Document uploaded. We'll check it when we review your application. |
| `partners.documents.errors.*` | This file type cannot be used. Upload a :types. · The file is too large. Upload a file under :mb MB. · The photo is too small to read. Take it closer. · We could not read this file. Try another one. · Enter an expiry date after today. · Enter an expiry date within 10 years. · Choose a file to upload. |
| `partners.documents.*` (S4.13) | Documents · You have not uploaded any documents yet. · This document expired on :date. Upload a new one. · Document · Status · Uploaded on · Expires on · Expiry · Expires today / Expires in :days day / Expires in :days days · Expired · Upload a new one |
| `partners.checklist.expired_on` | Expired on :date |
| `partners.nav.business` | Business |
| `partners.mail.document.*` | Action needed: your :document expires on :date · Action needed: your :document has expired · Upload a new one in the partner portal so your deals keep running. · Open the partner portal |
| `partners.health.checks.*` (S4.14) | Business checks are not set up. Partners upload documents instead. · The test driver is in use. Checks give made-up answers. |
| `partners.health.checks.*` (S4.15) | Business checks are working. · Business checks need the app ID and secret key. Partners upload documents until then. · We could not reach the business checks provider. Partners upload documents until it answers. · The business checks provider refused the app ID or secret key. Check them in Settings. |
| `partners.cac.*` (S4.16) | Type of registration · Registration number · As on your CAC certificate, for example RC 1234567. · Look up · Look up again · We found this registration · Check these details are right. · Legal name · Registered on · Address · Directors · Not given · This is right · Something is wrong · Correct the details · We'll check your changes when we review your application. · Save the details · Cancel · Details saved. · On file: :number |
| `partners.cac.roles.*`, `partners.cac.errors.*` (S4.16) | Director · Owner · Trustee · Enter a registration number like RC 1234567 · Enter the legal name, from 2 to 200 characters · Enter the address, up to 300 characters · Enter the registration date, on or before today |
| `partners.tin.*` (S4.16) | Tax number (TIN) · 8 to 14 digits, from your tax certificate. · Check · Check another number · Add your legal name first. · Add your legal name · Tax number on file: :number · The name on this tax number does not match your business name. Check the number, or upload your tax certificate. · Name matches · Name is close: we'll check it · Name does not match · Enter a tax number of 8 to 14 digits |
| `partners.nin.*` (S4.16) | National identity number (NIN) · 11 digits. We check it once and do not keep it. · Check · Checked · Enter an 11-digit NIN |
| `partners.checks.*` (S4.16) | We could not find :number. Check the number and try again, or upload your certificate. · We could not check this automatically. Upload your certificate and we'll check it by hand. · Upload your certificate instead · Upload your certificate · Or try the number again |
| `partners.bank.*` (S4.17) | Bank account · Account on file · You have not added a bank account yet. · :bank ending :last4 · Add your bank account · Change your bank account · Bank · Choose your bank · Bank name ("We cannot show a list of banks right now. Type the name of your bank.") · Account number ("The 10-digit number (NUBAN) of the account we pay into.") · Your password ("We ask again because this decides where money goes.") · Check and save · Name matches · Name is close: we'll check it · Name does not match · Waiting for a bank letter · Checked · We are checking it · Not accepted · The account name does not match your business name. Check the bank and number, or upload a letter from your bank. · We could not find this account. Check the bank and number, or upload a letter from your bank. · We could not check this account automatically. Upload a letter from your bank and we'll check it by hand. · Upload a letter from your bank · Bank letter · Upload letter · Letter uploaded. We'll check it. · Saved: "Bank account saved. The name matches." / "… The name is close: we'll check it." / "… but the name does not match." / "… Upload a letter from your bank so we can check it." |
| `partners.bank.errors.*` (S4.17) | Choose your bank · Enter the name of your bank · Enter a 10-digit account number · That password is not right. · To change your bank account after going live, contact us. · Save your bank account first. |
| `partners.mail.bank_account.*` (S4.17) | Security: the bank account for :business was changed · The bank account for :business was changed to :bank ending :last4. If you did not do this, contact us at once. |
| `partners.brands.*` (S4.18) | Brands · Add a brand · You have no brands yet. · Brand name · Logo · Primary · What it sells · Description · Tell members what you sell. The English description needs at least :min characters; each one can be up to :max. · Description (English) · Description (:language, optional) · Up to :max characters. :count used. · Choose a logo · Square works best. JPG, PNG or WebP, up to :mb MB. · Upload logo · Logo uploaded. · Make primary · This is now your primary brand. · Delete · Delete :name? · Its locations stay, with no brand. · Brand deleted. |
| `partners.brands.errors.*` / `.logo_errors.*` (S4.18) | Enter a brand name of :min to :max characters · You already have a brand with this name · Enter up to :max characters · Choose categories from the list · You can have up to :max brands. Delete one to add another. · You cannot delete your primary brand. Make another brand primary first. · Upload a JPG, PNG or WebP logo. · The logo is too large. Upload one under :mb MB. · The logo is too small. Upload one at least :px pixels on each side. · We could not read this file. Try another one. · Choose a logo to upload. |
| `partners.locations.*` (S4.19) | Locations · Add a location · You have no locations yet. · Where it is · Location name · Brand · All brands · Address · State · Choose a state · Local government area (optional) · Phone (optional) · Latitude (optional) · Longitude (optional) · From a map app: press and hold your shop, then copy the numbers. · Opening hours · One opening time and one closing time a day. · Copy Monday to Tuesday–Friday · Monday … Sunday · Mon … Sun · Closed · Opens · Closes · :open to :close · Today · Open today :hours · Closed today · Status · Mark as closed · Mark :name as closed? · Members will stop seeing it. · Location marked as closed. · Holiday hours · Days when you close or keep other hours. These replace your usual hours on that date. · No holiday hours yet. · Add holiday hours · Add · Date · Closed all day · Holiday hours added. · Holiday hours removed. · Remove · Remove holiday hours on :date. Summary: "Mon–Fri 8am to 8pm · Sat 9am to 2pm · Sun closed" |
| `partners.locations.errors.*` / `.holiday_errors.*` (S4.19) | Enter a location name of :min to :max characters · Enter an address of :min to :max characters · Choose a state · Enter up to :max characters · Enter a Nigerian phone number, like 0803 412 7756 · Enter both latitude and longitude, or neither · Enter a latitude inside Nigeria, between 4 and 14 · Enter a longitude inside Nigeria, between 2.5 and 15 · Choose one of your brands · You already have a location with this name and address. · You can have up to :max locations. Mark one as closed to add another. · Enter an opening and a closing time, or tick Closed · Enter times like 08:00 · Enter a closing time after the opening time · Enter one opening time and one closing time · Enter a date · Enter a date from today to a year from now · You already have holiday hours on this date. Remove them first. · You can add up to :max holiday dates. Remove one to add another. |
| `partners.locations.import.*` / `.export.*` (S4.21) | Import from a file · Import locations · Upload a CSV or Excel (.xlsx) file with one location per row. Next you match its columns and check every row. Nothing is saved until you say so. · File · CSV or XLSX, up to :mb MB and :rows rows. · The first row has column names · Upload and continue · Match your columns · First rows of your file · Which column has each detail? · We guessed from the column names. Check them before you go on. · Not in my file · Column :n · Check the rows · Discard this file · Check before saving · :count new · :count update(s) · :count already listed · :count with problems · Save :count location(s) · Change columns · Showing :count of :total rows. · Row · Result · Problem · Locations saved: :created new, :updated updated. · File discarded. · This import is already finished. · New · Update · Already listed · Brand not found. Add it on the Brands page first. · Hours not understood. Write them like Mon-Fri 08:00-18:00; Sun closed. · Download as CSV. Errors: Choose a file to upload. · The file is too large. Upload one under :mb MB. · Upload a CSV or XLSX file. · The file has no rows. · This file has more than :max rows. Split it into smaller files. · We couldn't read this file. Save it again as CSV or XLSX and upload it. · This file is no longer here. Files are kept for 24 hours. Upload it again. · Choose the column with the :field · Each column can be used once · Saving these would give you more than :max open locations. Remove rows or mark locations as closed first. |
| `partners.agreements.*` (S4.22, admin) | Agreements · New version · Edit version :version · Version :version · No agreement versions yet. · Version · Agreement · For example 1.0 or 2027-01. Letters, numbers, dots and dashes. · Starts on (Lagos time) · Starts · Partners must sign again · :language (optional) · Plain text. Leave a blank line between paragraphs, start a line with "- " for a list and "## " for a heading. · The short version · Full terms · What changed · Draft · Published · In force · Replaced · Signatures · Publish · Publish version :version? It cannot be changed after this. Partners who signed an earlier version get an email now and must sign this one by :date. · Publish version :version? It cannot be changed after this. · Version :version is published. Errors: Use letters, numbers, dots and dashes (up to 20) · This version already exists for this agreement · Write a summary of 50 to 3,000 characters · Write the full terms (up to 100,000 characters) · Say what changed (up to 3,000 characters) · Choose the date this version starts · The start date cannot be in the past. · The new version must start at least :days days from today, so partners have notice. |
| `partners.agreement.*` (S4.23, portal) | Partner agreement · Agreement (nav) · Version :version · In force from :date · Version :version · Starts on :date · Signed by :name on :date. · Download your signed copy (PDF) · We're making your signed copy. We'll email it to you. · The short version · Read the full terms · A new version starts on :date. · The partner agreement starts on :date. You can sign it now. · What changed · Sign version :version · Only an owner of :business can sign. · Type your full name to sign · I agree to the partner agreement for :business · Sign the agreement · The partner agreement is not ready yet. We'll email you when it is. · You signed the partner agreement. We'll email you a copy. · Sign the new version by :date. Errors: Type your full name (2 to 150 characters) · Tick the box to agree to the partner agreement · This version of the agreement cannot be signed. |
| `partners.agreement.pdf.*` (S4.23, PDF copy) | Partner agreement · This agreement is between · and · Full terms · Signature · Signed by (typed name) · Date and time (Lagos) · Account used · Reference · Signed online for :business in the partner portal. Keep this copy for your records. |
| `partners.mail.agreement_signed.*` (S4.23) | Your signed :brand partner agreement · Here is a copy of the partner agreement you signed on :date. Keep it for your records. |
| `partners.admin.partners.*` (S4.24, admin) | Partners · Set up a partner · No partners yet. · Business · Contact ("The person we invite to finish setting up. We send their sign-in link to this email. They confirm the phone number when they first sign in.") · columns: Business name, Type, State, Status, Set up by our team, Contact email, Sent for review, Review due · fields: Business name members see, Legal name, Type of business, Main category, Tier, State, Number of shops or branches, Contact name, Contact phone number, Contact email, CAC number, Tax number (TIN), Website (optional), Owner or director, Their role, Owner's full name, Status, Set up by our team, Handed over · (not confirmed yet) · Details · Edit details · Edit details: :name · Save details · Details saved. · Flags · No flags. · Setup checklist · No tasks yet. · Due :date · Early review asked :date · Filled in by our team · The partner signs this themselves. · Documents · No documents uploaded yet. · Expires :date · Download · Identity checks · No checks run yet. · Name score :score · :date · You need the "see partner identity checks" permission to see the answers. · Found · Not found · Could not check · Agreement signatures · Not signed yet. · Version :version, signed by :name on :date · Signed copy (PDF) · Team · Nobody yet. Use "Invite to finish" to add the owner. · No locations yet. · Invited · Active · Paused · Closed · Invite to finish ("We email the owner a link to set a password. They check what we filled in, add the rest and sign the agreement themselves.") · Send the invite · Invite sent. · Resend invite ("We send the owner a new link. The old one stops working when it expires.") |
| `partners.waive.*` (S4.24, admin) | Waive · Waive: :task · The partner sees your note as "Not needed: …". Write it for them. · Note for the partner · Task waived. Errors: This task cannot be waived. · Write a note of 5 to 500 characters |
| `partners.checklist.waived` (S4.24, portal) | Not needed: :note |
| `partners.checklist.not_handled` (pre-close, portal) | Not available yet. Contact us to finish this. |
| `partners.mail.invited_to_finish.*` (S4.24) | Finish setting up :business on :brand · Our partner team has started your application. Check what we filled in, add the rest and sign the agreement yourself. (then the team invitation's "Set your password" button, expiry line and sign-in link) |
| `partners.settings.errors.*` (S4.14) | Enter a score below the pass score (:score). · Enter a score above the review score (:score). |
| `partners.checklist.title` | Get ready to go live |
| `partners.checklist.progress` | :done of :total done |
| `partners.checklist.save_note` | Your progress is saved. You can come back at any time. |
| `partners.review.submitted` | Thanks. We'll review your application within :days working days. |
| `partners.review.changes` | We need a few changes before you can go live |
| `partners.live.title` | You're live! Members can now see your deals. |
| `partners.redeem.title` | Check a member's code |
| `partners.redeem.valid` | Code accepted. Give the member :discount off. |
| `partners.redeem.invalid` | This code is not valid. Ask the member to refresh it in their app. |
| `partners.redeem.used` | This code was already used at :time. |

### Help (`support.*`)
| Key | English |
|---|---|
| `support.centre.title` | How can we help? |
| `support.centre.search` | Search help |
| `support.article.helpful` | Did this help? |
| `support.article.thanks` | Thanks for telling us. |
| `support.contact.title` | Contact us |
| `support.contact.suggest` | These might answer your question |
| `support.contact.sent` | We've got your message. We usually reply within :time. |
| `support.request.reply` | :name replied to your request |

### Messages (`messaging.*`)
| Key | English |
|---|---|
| `messaging.inbox.title` | Messages |
| `messaging.inbox.empty` | No messages yet. We'll let you know about new deals here. |
| `messaging.prefs.title` | Choose what we send you |
| `messaging.prefs.required` | We always send messages about your payments and account. |
| `messaging.offline` | You're offline. Some things may be out of date. |

### Security (`identity.*`)
| Key | English |
|---|---|
| `identity.devices.title` | Security and devices |
| `identity.devices.where` | Where you're signed in |
| `identity.devices.this` | This device |
| `identity.devices.sign_out_all` | Sign out everywhere |
| `identity.devices.unknown` | See a device you don't know? Sign out everywhere, then contact us. We will never call to ask for your code. |
| `identity.devices.active_now` | :device · Active now |
| `identity.devices.last_used` | Last used :date |
| `identity.devices.sign_out` | Sign out |
| `identity.devices.signed_out_one` | Signed out of :device. |
| `identity.devices.signed_out_others` | Signed out on all other devices. |
| `identity.devices.signed_out_here` | You were signed out on this device. |
| `identity.sms.new_device` | :brand: new sign-in on :device at :time. Not you? In the app go to Me, then Security and devices, and choose Sign out everywhere. |
| `identity.pin.label` | App PIN |
| `identity.pin.hint` | Ask for a 4-digit PIN when the app opens |
| `identity.pin.on` | On |
| `identity.pin.off` | Off |
| `identity.pin.new` | New PIN |
| `identity.pin.confirm` | Type it again |
| `identity.pin.current` | Current PIN |
| `identity.pin.save` | Save PIN |
| `identity.pin.turn_off` | Turn off app PIN |
| `identity.pin.saved` | Your app PIN is on. |
| `identity.pin.removed` | Your app PIN is off. |
| `identity.pin.set_new` | Set a new PIN. |
| `identity.pin.never_share` | Never tell anyone your PIN. We will never ask for it. |
| `identity.pin.errors.length` | Enter 4 to 6 numbers |
| `identity.pin.errors.weak` | Choose a PIN that is harder to guess |
| `identity.pin.errors.mismatch` | The two PINs do not match |
| `identity.unlock.title` | Enter your app PIN |
| `identity.unlock.button` | Unlock |
| `identity.unlock.forgot` | Forgot your PIN? Sign in with a code |
| `identity.unlock.wrong` | That PIN is not right. You have :count tries left. |
| `identity.phone.title` | What's your phone number? |
| `identity.phone.body` | We'll text you a :length-digit code to check it's you. |
| `identity.phone.label` | Phone number |
| `identity.phone.hint` | Like 0803 412 7756 |
| `identity.phone.button` | Send code |
| `identity.phone.empty` | Enter your phone number |
| `identity.phone.never_ask` | We will never ask for your bank PIN, card PIN or password. |
| `identity.code.title` | Enter the code |
| `identity.code.sent_to` | Sent to :phone |
| `identity.code.change` | Change number |
| `identity.code.label` | :length-digit code |
| `identity.code.resend_in` | Send a new code in :time |
| `identity.code.resend` | Send a new code |
| `identity.code.by_whatsapp` | Send by WhatsApp instead |
| `identity.code.never_call` | We will never call to ask for this code. Do not share it with anyone. |
| `identity.code.button` | Continue |
| `identity.code.empty` | Enter the code we sent you |
| `identity.code.numbers_only` | The code is numbers only. Check the text message and try again. |
| `identity.code.resent` | We sent you a new code. |
| `identity.code.sent_whatsapp` | We sent the code to your WhatsApp. |

Sign-in code messages (`identity.codes.refused.*` when a code is not sent, `identity.codes.failed.*` when it is not accepted; one key per reason in `CodeRefusal` and `CodeFailure`):

| Key | English |
|---|---|
| `identity.codes.refused.region_not_allowed` | Enter a Nigerian mobile number |
| `identity.codes.refused.not_mobile` | Enter a mobile number. We cannot send a code to a landline. |
| `identity.codes.refused.resend_too_soon` | Wait :count seconds, then ask for a new code. |
| `identity.codes.refused.daily_cap_phone`, `.range_limited` | You've asked for a lot of codes today. Try again tomorrow, or contact us. |
| `identity.codes.refused.ip_limited`, `identity.codes.failed.too_many_checks` | You've tried too many times. Wait :count minutes, then try again. |
| `identity.codes.refused.sms_unavailable`, `.channel_unavailable` | We cannot send codes right now. Try again in a few minutes. If it keeps happening, contact us. |
| `identity.codes.failed.no_code` | We do not have a code for this number. Send a new code. |
| `identity.codes.failed.expired` | That code has expired. We can send you a new one. |
| `identity.codes.failed.wrong` | That code is not right. Check the text message and try again. |
| `identity.codes.failed.too_many_attempts` | You've tried too many times. Send a new code. |
| `identity.codes.failed.account_suspended` | Your account is paused. Contact us to find out why. |
| `identity.codes.failed.account_closed`, `.not_member_account` | You cannot sign in here with this number. Contact us if you think you should be able to. |
