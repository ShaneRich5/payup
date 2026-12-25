# User journeys

Who uses Payup, what they are trying to get done, and which screens carry the weight. Written to inform design work, so every step names the screen and its route.

Everything described as built is what the code does today. Gaps are marked and linked.

## The two roles

**The organizer** paid the bill and wants their money back without chasing anyone. They are signed in and see every screen behind auth.

**The payer** never signs in. They arrive from a link someone pasted into a group chat, on a phone, and they see exactly one screen: `/pay/{token}`.

That asymmetry sets the design priority. The organizer is invested and will forgive a rough screen. The payer has no investment, no account, and no context — if that one screen looks untrustworthy or confusing, they close it. A merchant role is scoped but not built ([#17](https://github.com/ShaneRich5/payup/issues/17)).

## Organizer stories

| As the organizer I want to… | Today |
| --- | --- |
| Enter a bill quickly while still at the table | Built — `/bills/create` |
| Photograph the receipt instead of typing it | Built — `POST /receipt-scans`, through the Laravel AI SDK. `OCR_DRIVER` defaults to `fake`, so it is unproven against real receipts ([#6](https://github.com/ShaneRich5/payup/issues/6)) |
| Check the items against the photo, and retry a bad scan | Built — the photo is kept with the bill and opens full size on the create, edit and bill pages. Rescan re-reads it without re-uploading, and offers the result as a suggestion rather than overwriting edits |
| Reuse the same people across bills | Built — `/recipients`, an address book, not per-bill retyping |
| Record who had what | Built — `/bills/{bill}/splits`, one tap per person splits an item evenly |
| Take a share of a dish I shared | Built — **Add me** on the bill page puts the organizer on it ([#49](https://github.com/ShaneRich5/payup/issues/49)); their share shows as "Your share" and is never requested |
| Charge uneven shares of one item | Built — the item's split editor on `/bills/{bill}/splits`: by shares ([#50](https://github.com/ShaneRich5/payup/issues/50)) or exact amounts ([#27](https://github.com/ShaneRich5/payup/issues/27)) |
| Let one person cover tax and tip | **Not built** — backlog, [#28](https://github.com/ShaneRich5/payup/issues/28). Tax, tip and fees are spread in proportion to each person's items |
| Cap what someone pays when they are short | **Not built** — [#51](https://github.com/ShaneRich5/payup/issues/51) |
| Ask each person for exactly their share | Built — `POST /bills/{bill}/payment-requests` |
| Tell them, without leaving the app | **Partial** — the first link is still copied by hand; after that, **Email reminder** (if the person has an email, once a day) or **Copy a reminder** for the chat ([#70](https://github.com/ShaneRich5/payup/issues/70)) |
| See who has paid | Built — request statuses and each request's activity log, on the bill and across bills at `/payment-requests`; part payments recorded with an amount ([#71](https://github.com/ShaneRich5/payup/issues/71)) |
| Be nudged about what's still out | Built — a weekly email of requests waiting more than three days, opt-out under Settings › Notifications |
| Fix a bill after sending | Built — the bill is locked while requests are out; cancel them, edit, and send again to reissue |
| Trust the arithmetic | Built — see [`split-math.md`](split-math.md); every send allocates the whole bill, so a later send never charges tax, tip and fees twice ([#48](https://github.com/ShaneRich5/payup/issues/48)) |

## Payer stories

| As the payer I want to… | Today |
| --- | --- |
| See what I owe without making an account | Built — `/pay/{token}`, public and unauthenticated |
| See what I am paying *for* | **Thin** — the page shows the bill's title and total, never the items behind it. The commonest question a payer has is the one the screen does not answer |
| Pay with an app I actually have | Built — every method the organizer accepts, each a deep link with the amount and note pre-filled |
| Know the organizer got it | Built — **I've paid** on the page tells the organizer, and the page then says it's waiting for them to confirm ([#67](https://github.com/ShaneRich5/payup/issues/67)); part payments show as "$20.00 of $33.54 received" |

## Journey 1 — First run

1. `/` — the welcome page, then `/register`. Email and password; passkeys and two-factor are available afterwards under `/settings/security`.
2. `/payment-methods` — add a handle, such as a Venmo username. The first method added becomes the default automatically.
3. `/payment-methods/preview` — see the payer's page with a placeholder amount, before any bill exists. **Share this preview** mints a real public link at `/preview/{token}`.
4. `/recipients` — add the people you split with regularly.

**Steering a new account:** the bills list opens with a three-step "Get set up" checklist (add a payment method, add people, start a bill). Each step ticks itself off when its data exists, and the card disappears once all three are done. Empty states on each page point at the next step. Requests can't be sent until the owner has a payment method, so a payer never lands on a page with nothing to tap ([#68](https://github.com/ShaneRich5/payup/issues/68)).

**Walking through the first bill:** while an account has no other bill, short Driver.js tours start by themselves on `/bills/create`, `/bills/{bill}` and `/bills/{bill}/splits`: scan, fix the items, add people, assign, send. Each runs once per browser (remembered in `localStorage`, not on the account), and closing one with its × ends all of them. **Show me around** in each page's header replays that page's tour on any unlocked bill. The copy lives in `resources/js/lib/bill-tour.ts`.

## Journey 2 — The main loop, dinner to paid

1. **Enter the bill** — `/bills/create`. Photograph the receipt or type the items. Extracted items are always editable; correcting them is the expected path, not a failure. Tap the photo to check them against it; a rescan offers its result as a suggestion. Tax and tip are flat amounts read off the receipt. The first scan also names the bill after the merchant and dates it from the receipt; a rescan never changes either. Per-item extras and bill-level fees or promos can be added here.
2. **Check it over** — `/bills/{bill}`. Totals, the people on the bill, and inline adding of recipients.
3. **Assign** — `/bills/{bill}/splits`. Pick a person, tap the items that were theirs; the organizer can add themselves with **Add me** and take their own dishes. An item's split editor divides it by shares or exact amounts instead of evenly. A running unassigned remainder is shown; whatever stays unassigned is the organizer's to cover, deliberately, and is never treated as an error.
4. **Send** — back on `/bills/{bill}`. One request per person who has something assigned, except the organizer. Each amount is their assigned items plus a proportional share of tax, tip and fees, frozen at that moment. From here the bill is locked until every request is cancelled.
5. **Deliver** — copy each link and paste it into the group chat. Payup does not send anything.
6. **They pay** — the payer opens `/pay/{token}`, which flips the request to Viewed, and taps a method. Their payment app opens with the amount and note filled in. The money moves outside Payup.
7. **Close it out** — the payer taps **I've paid**, and the organizer confirms it; or the organizer marks the request paid themselves, optionally with the method, or records a part payment. Unpaid requests can be chased from the bill or `/payment-requests` with a reminder.

**Where this loop breaks today:** delivery is manual (step 5); and editing a bill after assigning clears the splits, because items are replaced rather than matched by id — which now also means correcting a bill after sending is cancel, edit, re-assign, resend.

## Journey 3 — The payer, one screen, under a minute

A payer arrives with no context, from a chat thread, on a phone, probably still at the table. Their questions, in the order they ask them:

1. How much? — answered, and it should be the loudest thing on the screen.
2. Who is this for? — answered by name and initials.
3. What is it for? — only the bill's title. Their share of the items, and of tax and tip, is known by the server but never shown.
4. Can I pay the way I normally do? — answered, with the default method first.
5. Am I done? — they can say so with **I've paid**; the page then reads "waiting for the organizer to confirm" until it's marked paid.

Questions 3 and 5 are where this screen loses trust, and both are design problems more than engineering ones.

## Journey 4 — Rehearsal, before any bill exists

`/payment-methods/preview` renders the payer's view with an amount the organizer types in, and can mint a public `/preview/{token}` from it. A preview carries an amount and a description only — no recipient, no status, nothing owed. It exists so the organizer can see what they are about to send, and so a single link can collect for something that was never a restaurant bill.

## Journey 5 — Chasing and closing out

`Sent → Viewed → Says they paid → Partially paid / Paid`, or `Cancelled`. A cancelled request keeps its row so the bill's history stays honest, and the next send reissues it with a fresh link; one with money recorded against it can't be cancelled. Requests never expire.

`/payment-requests` is the chasing screen: every request across bills, outstanding by default, filterable by person, with totals still out and received across everyone (never per person). Each request carries an activity log — sent, opened, said they paid, payments, reminders — visible to the organizer only. Reminders go by email when the person has an address (once a day at most) or as a copied message otherwise, and the organizer gets a weekly digest of anything waiting more than three days.

## What this means for the redesign

- **The pay page is the front door.** It is the only screen a non-user ever sees, and it is judged in a noisy group chat on a small screen. It has to look trustworthy instantly, and it should answer "what am I paying for".
- **The assign-items screen is where the real work happens.** It is the one screen with a task rather than a summary, so tap targets, density and the running remainder matter more than decoration.
- **Amounts are the content.** They deserve a deliberate typographic treatment and tabular figures, at a size that reads when a phone is held across a table.
- **Status has to be glanceable** in the requests list, and must not rest on color alone — both for accessibility and because the status list will grow.
- **Empty states are the onboarding.** No bills, no recipients, no payment methods: each one is the best chance to point at the next useful step.

## Not modeled, on purpose

Payup never moves money and never keeps a running balance between people. There is no cross-bill "Alex owes you $34" view. A bill, its totals, and the status of its requests are the whole of it — see [`decisions.md`](decisions.md).
