# Decisions and open questions

A running record of what is settled and what is not, so the same debates do not get re-litigated from memory.

## Settled

**Adopted the reconstructed original design over the from-scratch rebuild's first schema.**
The rebuild started with an original schema (`Bill` → `LineItem` → `Participant`, a derived `Adjustment`/`Split`). Recovered notes from the original scoping session described a different, more thought-through design — `Bill` → `BillItem` → `BillItemSplit`, reusable `Recipient`s, and a `PaymentRequest` with its own reminder/event history. The recovered design is better in three concrete ways the original schema missed: it can express a per-item modifier (extra cheese on one person's burger), it tracks payment-request activity as first-class rows instead of a couple of timestamp columns, and it stores split amounts as resolved cents instead of re-deriving them from shares on every read. The rebuild's schema, models, controllers, and tests were reworked to match it. See [`data-model.md`](data-model.md).

**Payup does not move money.**
It tracks amounts owed and payment-request status. Actual transfers happen in Venmo, Cash App, and friends. This keeps Payup out of payment processing, regulatory scope, and holding funds.

**Payment methods are stored handles, not integrations.**
A payment method is a user-entered provider plus a public handle or deep link. No OAuth, no provider APIs, no verification in v1. This collapses what would have been the largest integration surface in the project into a CRUD form.

**No running balance between users.**
A bill has its own totals; nothing sums a person's standing across bills. There is no "Alex owes you $34 overall" view, and adding one would change the data model substantially.

**There is no separate payments/receipts ledger.**
Whether a payment request has been paid lives on `PaymentRequest.status` (`sent` → `viewed` → `reported_paid` → `partially_paid` / `paid`, or `cancelled`), not a dedicated `Receipt`/`Payment` table. The amounts the owner records as received (`payment_request_payments`, [#71](https://github.com/ShaneRich5/payup/issues/71)) are bookkeeping that status follows, not a ledger: no transaction ids, refunds or reconciliation. This reverses an earlier decision in this file ("receipts are immutable") from the first schema, which introduced an immutable payment-proof entity before there was any payment processing to justify it. A real payments ledger is worth adding once Payup integrates a provider (Stripe, ACH) and needs transaction ids, refunds, and reconciliation — not before. See [`data-model.md`](data-model.md).

**A bill's totals are stored columns, recalculated on write — not derived on read.**
This is the opposite of an earlier decision in this file. `subtotal_cents` and `total_cents` live directly on `Bill` and are recalculated by `Bill::recalculateTotals()` every time items, tax, or tip change, then saved. The tradeoff is explicit: every write path that touches a bill's items has to remember to call `recalculateTotals()`, or the stored total silently disagrees with the items. In exchange, a bill's own row is always a complete, queryable snapshot — the index page can list totals without loading every bill's items, and a `PaymentRequest`'s frozen `amount_cents` has something stable to be a snapshot _of_.

**OCR is best-effort and required for the MVP.**
Accuracy is explicitly _not_ expected to be high. Manual correction is a normal step in the flow, not a fallback for rare failures. The UX must make correcting items fast.

**No per-item OCR confidence scoring in the MVP.**
All extracted items are presented identically and are equally editable. Possible later enhancement.

**The scanned photo is kept, privately, and a rescan suggests rather than overwrites.**
The photo is what the owner corrects against, so it is stored on a private disk and shown next to the bill form, rather than thrown away after OCR. A bill can't exist before its scan, so the photo first waits as a `ReceiptUpload` and is attached when the bill is saved. Unclaimed uploads are pruned after a day. The first scan of a new bill fills the empty form. Every later scan, and any rescan of a saved bill, is shown as a suggestion with three choices: replace my items, add as new lines, or keep mine. Overwriting hand edits without asking would punish the correcting that this flow expects.

**OCR goes through the Laravel AI SDK, with an explicit fake driver kept alongside it.**
The hand-written HTTP call to Anthropic and its JSON parsing were replaced by a `ReceiptReader` agent with a structured-output schema ([#29](https://github.com/ShaneRich5/payup/issues/29)). `OCR_DRIVER=fake` stays the default rather than relying on the SDK's test-only `Agent::fake()`: that guards development against accidental spend, and the SDK fake is still what tests of the real provider use.

**Every table uses a ULID primary key, including `users`.**
Bill, bill item, and recipient ids appear in URLs and shared split links, so a sequential integer would let anyone enumerate other people's bills and read the total count off the newest id — that part is a real security argument. `users.id` never appears in a URL, so switching it was a consistency choice, not a security one: every foreign key in the schema (`sessions.user_id`, `passkeys.user_id`, `bills.owner_id`, `recipients.owner_id`) now has a matching type on both sides, and there's one id format to reason about instead of two. `User` uses Laravel's `HasUlids` trait like every other model in the domain; Fortify, passkeys, and sessions needed no changes beyond the column type, since none of them assume an integer id.

ULIDs are used rather than UUIDv4 because they sort lexicographically by creation time, so `order by id` stays meaningful and index locality stays reasonable.

Routes constrain bill-domain parameters with `whereUlid()`, so a guessed integer never reaches a query. The `bill_recipient` pivot table has no primary key of its own — pivots don't need one. `passkeys.id` was left as a plain auto-incrementing integer; it's never referenced by anything outside its own table and carries no such tradeoff either way.

**Money is stored as integer cents, never a float.**
`0.1 + 0.2 != 0.3`, and a bill is not the place to discover that. Dollars are converted to cents at the HTTP boundary: validation caps prices at two decimal places, and the form request narrows the payload into a typed shape before any action sees it, so the action never receives loose request data — which is also what lets the same action eventually serve a mobile or MCP client.

**A recipient is reusable across bills; it never becomes a `User`.**
`Recipient` has no link to `User` at all — not even a nullable one. A recipient is a name (plus optional email/phone) owned by the bill owner's address book, attached to as many bills as that owner likes via the `bill_recipient` pivot. Removing someone from a bill detaches the pivot row; it never deletes the `Recipient`, so they're still there for the next bill.

This replaces the first schema's `Participant`, which was a per-bill row with a nullable `user_id`, auto-created for the bill's organizer, and required retyping every guest on every bill. Notably, **the bill's owner is no longer automatically added as a recipient of their own bill** — that behavior existed for `Participant` and was not carried over, since a `Recipient` now represents someone being asked to pay, and the owner is the one collecting. If the owner also owes a share, they add themselves explicitly with **Add me** — see "The owner can be a recipient of their own bill" below.

**A payment request's amount is frozen at send time; the bill's totals are not.**
`Bill.total_cents` is recalculated live whenever the bill changes. A `PaymentRequest` is a claim made at a point in time, so it snapshots `amount_cents` when sent — correcting a bill afterwards must not silently change what someone was already asked for. A stale request is cancelled and reissued rather than edited. Its public link uses a high-entropy `token` rather than the row's ULID, because ULIDs are time-ordered and the link is the only thing protecting a page that people open without an account.

**An item can be split between several people, so splits are a table — not a column on `bill_items`.**
The v1 proof-of-concept ([payup-old-v1](https://github.com/ShaneRich5/payup-old-v1)) assigned each item to at most one payer with a single nullable FK (`bill_items.payment_request_id`) and no join table at all. That's a smaller schema, but it can't represent a shared appetizer — you'd have to enter it as three separate line items to split it three ways. `BillItemSplit` costs one table and buys the shared-item case outright.

**A split points at a `Recipient`, not at a `PaymentRequest`.**
Hanging splits off the request looks tempting — a request already carries both the bill and the recipient — but a `PaymentRequest` doesn't exist until the owner sends it, while assignment necessarily happens before that. Making it work would mean creating requests eagerly in a `Pending` state (a status this file explicitly declined to add), giving them a live-recalculated `amount_cents` instead of an amount frozen at send, issuing a public token before there's anything to send, and splitting deletion into two behaviors (withdraw-before-send vs. cancel-after-send). Pointing at `Recipient` leaves `PaymentRequest` exactly as it is: created once, at send, frozen.

**`bill_recipient` stays, because membership and allocation are different questions.**
With splits in place the pivot looks redundant — both tables connect a bill to a recipient. They don't answer the same thing: `bill_recipient` is "Alex is splitting this bill," true from the moment they're added; `bill_item_splits` is "Alex has these items," true only after assignment. Deriving membership from splits alone would mean a newly added person has no row anywhere tying them to the bill, so they couldn't appear in the picker to be assigned their first item — and there'd be nowhere to record someone who's present but ended up owing nothing.

**An item can be split evenly, by shares, or by exact amounts — even stays the one-tap default.**
Uneven splits help a bill balance the way the table actually ate ([#50](https://github.com/ShaneRich5/payup/issues/50), [#27](https://github.com/ShaneRich5/payup/issues/27)). Even and by-shares both run the item's `total_cents` through `AllocateBillTotal::allocate()` — equal weights or integer weights — so they always sum to exactly the item. Exact amounts are taken as typed and validated: they may fall short of the item (the shortfall is the owner's, like an unassigned item) but never exceed it. All three store resolved cents; `BillItemSplit.shares` keeps the weight only so the editor can show it again. This supersedes "item splits are an even division; custom amounts aren't built."

**The owner can be a recipient of their own bill.**
Settles the open question that used to sit below ([#49](https://github.com/ShaneRich5/payup/issues/49)). **Add me** creates — once — a `Recipient` with `is_self` set in the owner's address book and puts it on the bill. It's assigned items like anyone else and shares in the proportional allocation of tax, tip and fees, which is what makes the bill balance when the owner ate too. It never receives a `PaymentRequest`; the bill page shows it as "Your share". A database row was chosen over a UI-only mechanism so the allocator, the splits and the eventual API all treat the owner exactly like any other person on the bill, with one flag deciding who gets asked to pay.

**An unassigned item is the owner's to cover, and sending isn't blocked on a fully assigned bill.**
Requests total the assigned items plus the whole bill-level pool, so anything unassigned simply isn't asked of anyone. Rather than refusing to send until every item has a name on it, the remainder is shown on both the bill page and the assignment page as what the owner is covering. That matches what actually happens at a table — the organizer picks up the odd dish — and keeps a deliberate choice from being punished as an error.

**A recipient with nothing assigned is skipped when sending, not sent a $0 request.**
A live request blocks a second one for the same pair, so a $0 request for someone who simply hasn't been assigned anything yet would have to be cancelled before they could be billed properly. Skipping them costs nothing.

**A bill item's splits store resolved amounts, not shares.**
`BillItemSplit.amount_cents` is the actual number of cents assigned, decided once when the split is made. This replaces an earlier `shares`-based design (`LineItemAssignment`, "2 of 3 shares to this person") that re-derived the dollar amount on every read using a largest-remainder rounding algorithm. Storing the resolved amount means rounding is settled once and the number in the database is auditable — it never silently changes if a rounding algorithm is later tweaked.

**A bill item's stored total includes its modifiers; a modifier's sign carries its meaning.**
`BillItemModifier.amount_cents` is one signed integer rather than a magnitude plus an `is_discount` type column — a positive amount adds to the item, a negative one discounts it, and every place that sums modifiers (`BillItem::recalculateTotal()`, the bill form's live subtotal) just adds them, with no branch on type. `BillItem.total_cents` includes its modifiers once summed in, so `Bill::recalculateTotals()` one level up doesn't need to know modifiers exist at all — it just sums `bill_items.total_cents` as it always has. Modifiers are entered as part of an item in the bill form and replaced wholesale on every save, since no modifier's identity is referenced.

**A bill-level modifier states its direction explicitly; an item modifier uses the sign of its amount.**
`BillModifier` carries `operation` (`add` / `subtract`) next to `calculation_type` (`fixed` / `percentage`), while `BillItemModifier` keeps a single signed `amount_cents`. The two look inconsistent on purpose. An item modifier is always money, and `-3.00` reads unambiguously as a discount. A bill modifier may be a rate, and `value: -10` on a percentage reads as neither clearly "10% off" nor "-10% added"; a sign convention that only makes sense for one of the two calculation types is worse than a column. Storing direction separately also means the owner types the number they see on the receipt — `10`, next to a Subtract picker — instead of remembering to lead with a minus. The cost is one more column and one more thing to get right in a factory or a fixture.

**A modifier is measured against its stage's base, never a running total.**
A `pre_total` modifier resolves against the item subtotal; a `post_total` one resolves against the pre-total. So percentages never compound with each other, and reordering two modifiers in the same stage cannot change any total. This is what a receipt actually does — a large-party gratuity is a percentage of the food, not of the food plus the last fee that happened to be entered first — and it removes a class of bug where the answer depends on insertion order. The consequence is that `sort_order` is display order only. The alternative (each modifier applying to the running total) would make order meaningful and let an owner express compounding charges; nothing on a real receipt has needed that, and it would make every total depend on a sequence nobody deliberately chose.

**Tax and tip stay dedicated columns on `Bill` rather than becoming modifiers.**
Expressing them as post-total modifiers would be more consistent, and was considered. They stay columns because they are the two adjustments that are on essentially every bill, are read off a receipt as flat amounts rather than rates, and are wanted as their own figures for display, OCR mapping, and eventual reporting — none of which survives being one row among many in a generic table. They are applied at the post-total stage, so the order of operations is unambiguous either way. Folding them in later is a data migration plus a UI change, not a schema redesign; folding them in now would have meant rewriting the form, the OCR target shape, and every existing test for no behavior anyone asked for. Revisit if a bill ever needs two tax lines, or a tax rate rather than a tax amount — at that point tax wants a rate, a base, and a stage, which is exactly a modifier, and a third stage between the two (tax on the discounted subtotal, gratuity on the pre-tax subtotal) becomes necessary.

**Everything the bill adds on top of its items is allocated to recipients proportionally, once, when a request is generated.**
This settles the open question that used to sit below. Item-level money follows the item, and therefore whoever is assigned it. Everything else — both modifier stages, tax, and tip — is treated as a single pool and allocated in proportion to each recipient's share of the assigned item total, resolved with the largest-remainder method and ties broken by recipient id (`AllocateBillTotal`). One pool rather than per-modifier allocation: allocating each modifier separately rounds N times and hands out N leftover cents instead of one, with nothing gained. Proportional rather than equal: someone who ordered a $6 coffee should not carry the same share of a 20% gratuity as someone who ordered a $60 steak. Manual overrides (one person covering the whole delivery fee) are deliberately not modeled yet — see Open. `AllocateBillTotal` was built and tested ahead of `PaymentRequest` and `BillItemSplit`, because it is the piece that decides what a request asks for and it was cheaper to settle the math while the calculation rules were being written than to re-derive it later. `PaymentRequest` now calls it for real; `BillItemSplit` still doesn't exist (see below).

**Superseded — payment requests split every bill evenly until `BillItemSplit` existed.** `SendPaymentRequests` used to give every recipient an equal weight into `AllocateBillTotal`, for both the item subtotal and the bill-level pool on top. It shipped as a real, useful limitation rather than a mock, and the prediction held: swapping in real per-recipient item totals changed only the call site — the allocator and `PaymentRequest` were untouched. Requests now follow actual assignments (see above, and [`split-math.md`](split-math.md)).

**A payment request's status starts at `Sent`, never `Pending`.** The documented lifecycle includes `pending`, but this app has no notification channel ([#19](https://github.com/ShaneRich5/payup/issues/19)) — there is no delivery step for a request to be pending _in_. The link exists and works the instant the row is created; "sending" it is something the owner does themselves, outside the app. `pending` stays defined on `PaymentRequestStatus` for the day a real channel exists and that gap becomes real, but no code path produces it today.

**Cancelling a `PaymentRequest` keeps the row; revoking a `PreviewLink` deletes it.** Both are public links behind a token, but they mean different things once they're gone. A `PaymentRequest` records that money was actually asked for — a bill's history should still show that, even for a request that was called off, so `cancel()` is a status change and the public page keeps loading (showing a cancelled state). A `PreviewLink` is a rehearsal with no history value; deleting it and 404ing is the whole point of "revoke."

**A bill with live payment requests is locked; cancelling unlocks it and lets requests be reissued.** People pay against the amount frozen in their request, so once any non-cancelled request exists (paid ones included), nothing that decides what anyone owes may change: items, modifiers, tax, tip, who's on the bill, who was assigned what. `BillPolicy::update` refuses those writes and the UI hides their controls. To correct a bill the owner cancels its requests, edits, and sends again. The old unique `(bill_id, recipient_id)` constraint became a partial unique index on non-cancelled rows, so a cancelled request is history rather than a dead end, and the next send reissues it with a new token. This supersedes "a recipient gets exactly one `PaymentRequest` per bill."

**Every send allocates the whole bill, then fills in only the missing requests.** Allocating just the recipients in the current batch handed each batch the entire tax/tip/fee pool and double-charged it ([#48](https://github.com/ShaneRich5/payup/issues/48)). `SendPaymentRequests` now allocates across everyone with items (the owner's own share included) and creates requests from that allocation for those without a live one. The lock is what makes this sound: the allocation can't move between batches, so a reissued request asks for exactly what the cancelled one did.

**Payment requests never expire.** An ask for money a friend owes doesn't stop being owed after a deadline, and an expired link would only push the organizer into chasing people outside the app. `Expired` was removed from `PaymentRequestStatus`. Reminders replace it, for both sides ([#70](https://github.com/ShaneRich5/payup/issues/70)).

**A request's history is one activity log, and the payer never sees it.** `payment_request_events` records every change from the actions that make it ([#69](https://github.com/ShaneRich5/payup/issues/69)), with the status column still the fast current state. Payer IP and user agent are kept only on public-page events, and only for 90 days: long enough to make sense of a dispute about whether a link was opened, short enough not to become a tracking record of someone with no account.

**A payer saying "I've paid" is a claim, not a payment.** The public page only has the link to protect it, so the report moves a request to `reported_paid` and nothing more ([#67](https://github.com/ShaneRich5/payup/issues/67)); the owner confirms it by recording the payment or dismisses it. The method a payer can name is limited to the providers the owner accepts, and the endpoint is throttled per IP and token.

**Partial payments are a table, and they freeze cancelling.** One row per amount received keeps "$20 now, the rest Friday" as history rather than a single overwritten number ([#71](https://github.com/ShaneRich5/payup/issues/71)). The frozen `amount_cents` never changes, overpaying is rejected, and a request with money against it can't be cancelled: a reissue would ask for the full amount again and lose what was paid.

**The requests list shows totals per status, never per person.** `/payment-requests` lists every request across bills and can filter by person ([#72](https://github.com/ShaneRich5/payup/issues/72)), which is exactly where a running balance would creep in. So totals (still out, received) are only shown across everyone, and are dropped whenever a person filter is applied.

**Reminders: email when there's an address, otherwise a message to copy.** Payup emails a payer their link at most once a day per request; without an email the owner copies a ready-made message, and that's recorded too, so the activity log shows the chase either way ([#70](https://github.com/ShaneRich5/payup/issues/70)). The organizer gets a weekly digest of requests outstanding for more than three days, opt-out in settings. Mail stays on the log mailer in production until a provider is chosen; nothing here needs a queue worker.

**The payment-methods preview is private by default; sharing it is a separate, explicit action.**
`/payment-methods/preview` shows the owner their own payment methods laid out the way a `PaymentRequest` page will look, with an editable placeholder amount and description — inspired by [owe.zone](https://timo.sh/owezone)'s single-link, all-payment-methods-at-once concept. It's built entirely from `PaymentMethod` data the owner already has, so it works before a single bill or payment request exists. Clicking **Share this preview** snapshots the currently entered amount/description into a `PreviewLink` at a public, unauthenticated URL — a real, working share link, not a mockup of one.

**`PreviewLink` is not `PaymentRequest`, and won't become it by accretion.** No recipient, no status, no reminders, no way to mark it paid — it's a rehearsal, not a real ask for money, and the temptation to keep bolting fields onto it as #25 gets closer is exactly what this entry is here to head off. When `PaymentRequest` is built, it should be its own table with its own controller; `PreviewLink` stays what it is. The two look similar for a reason — the preview is a rehearsal of the real page — not because they're meant to converge.

`PaymentRequest` is now built, as its own table with its own controller, exactly as planned here — the one thing shared between them is the token-generation logic itself (`GeneratesShareToken`), which was extracted into a small trait once a second model needed the identical "high-entropy value, unique, generated on create" behavior. That's a mechanical detail two unrelated models both need, not a sign the two entities are converging.

**This page carries the app's one deliberate dose of personality.**
Payup's copy is plain and functional everywhere else ("Payment methods," "People," "Add someone"). The preview's mock card gets one playful line — "Pay however's easiest — they all land in the same place" — because it's a rehearsal of the moment a friend actually has to dig out a payment app, which is the exact friction owe.zone's tone was built to defuse. Scoped to this one page on purpose; the rest of the app's tone is unchanged.

**Recipients and payment methods are primary nav destinations, not settings.**
`Recipient` and `PaymentMethod` both share the same shape of problem: they're reusable entities with no natural home outside a specific bill or a buried settings page, so each got a standalone index page (`/recipients`, `/payment-methods`) and a spot in primary navigation — **Bills | People | Payment methods** — rather than living only inside a bill's show page or under Settings. `PaymentRequest`, once built, will need the same treatment (a cross-bill "requests I've sent" view), which is why the nav was built as a small shared list (`resources/js/lib/primary-nav.ts`) instead of duplicated markup — adding a fourth destination later is one array entry, not two rewritten components. Settings (profile/security/appearance) stays in the account menu; it's per-account configuration, not something a user navigates to as a destination.

**Primary nav is a header (desktop) and a bottom tab bar (mobile), not one shared component.**
At phone width there's no room for a logo, three nav links, and an avatar in one header row — something has to move. Below the `sm` breakpoint, the three destinations move to a fixed bottom tab bar instead of the header; above it, they sit inline in the header next to the logo. Both read from the same `primaryNavItems` array, so the two surfaces can't silently drift apart on which destinations exist or what their icons/labels are — only their layout differs.

**Payment providers are a closed enum; a user's first payment method becomes their default automatically.**
`PaymentProvider` is a backed PHP enum (Venmo, PayPal.me, Cash App, Zelle, Other) rather than a free string, so an unrecognized provider is a validation error instead of silent junk in the column — the tradeoff is a code change to add a new provider, which is rare and cheap compared to the app not knowing what "Zele" (typo) means. The first payment method a user adds is marked default without being asked, because a brand-new account with zero payment methods and no default serves no one once they share a bill. `PaymentMethod::markAsDefault()` demotes the previous default inside a transaction. Deleting the current default does not auto-promote another — an explicit choice is better than the app guessing.

**A request's link publishes payment methods only while there is something to pay.**
`/pay/{token}` sends the owner's methods for a request that is sent, viewed (or, later, partly paid). Once it is paid or cancelled, the page still loads and shows its status, but the methods are left out. The link is the only thing protecting the page, and a settled ask has no reason to keep advertising someone's handles. See [#11](https://github.com/ShaneRich5/payup/issues/11).

**Sending requests needs a payment method.**
`SendPaymentRequests` refuses, with a validation error on `payment_methods`, while the owner has none. It sits in the action rather than the controller so the web and the API both enforce it. Without it, every payer would open a link with nothing to tap. See [#68](https://github.com/ShaneRich5/payup/issues/68).

**Abuse limits are named rate limiters, per user for writes and per IP for public links.**
Defined in `AppServiceProvider::configureRateLimiting()` ([#13](https://github.com/ShaneRich5/payup/issues/13)):

| Limiter | Covers | Limit |
| --- | --- | --- |
| `public-links` | `/pay/{token}`, `/preview/{token}` | 60 a minute per IP overall, plus 15 misses (404s) a minute per IP |
| `owner-writes` | payment-method and preview-link writes, web and API | 30 a minute per user |
| `payment-requests` | send, mark paid, cancel, remind, dismiss a report, web and API | 30 a minute per user |
| `payment-request-reports` | the payer's "I've paid" on `/pay/{token}` | 5 a minute per IP and link |
| `receipt-scans` | OCR, web and API | 10 a minute per user |
| `api-token`, `api-register` | API sign-in and sign-up | 5 a minute |

The overall public allowance is generous because a whole table may open the same link from one restaurant's wifi. The 404 budget is what stops token guessing: once an IP spends it, that IP is shut out of every link until the minute resets.

**A payment method's owner is checked in the controller, not the route.**
`PaymentMethodController` uses implicit route model binding (any user's `PaymentMethod` resolves), then asserts `$paymentMethod->user_id === $request->user()->id` before acting, aborting with 404 rather than 403 — consistent with how a bill's ownership is checked elsewhere in this app. `Bill` has since moved to a `BillPolicy` (see below); payment methods, recipients and payment requests still check ownership in their controllers and should move to policies the same way.

**Editing a bill matches items up by id, keeping their splits.**
This supersedes "editing a bill replaces its items wholesale" ([#79](https://github.com/ShaneRich5/payup/issues/79)), which deleted and re-inserted every item, so any correction (even a typo in the title) cleared who was assigned what. The edit form now submits each saved item's id. The guarding that was the reason not to is cheap: ids are only looked up among the bill's own items, so an unknown or foreign id simply becomes a new item and never touches anyone else's. When an edit changes an item's total, its even and by-shares splits are re-run with the same weights; exact amounts stay while they fit and are cleared once they don't, never scaled. Items gained a `sort_order`, like bill modifiers, so an item inserted between two others stays where it was put instead of sorting to the end by id.

**Bill visibility and editability live in `BillPolicy`.**
Bills resolve by route model binding and every bill route authorizes against `BillPolicy`. `view` is ownership, denied as a 404 rather than a 403 — you should not be able to learn that a bill exists. `update` is ownership plus "not locked" (see above), and the lock is denied as a 403 with a message. Form requests on bill routes authorize before validating, so someone else's bill is never answered with validation errors about it. This replaces resolving bills through the current user's own bills, which was always meant to move to a policy once "may change" meant more than "owns it".

**No production data to migrate.**
The rebuild starts from a clean slate: nothing from the original app is carried over.

**Production runs on Render and Neon, not Dokku and Supabase.**
The 2026-11-08 plan was a Dokku app on the DigitalOcean droplet shared with other projects, with Supabase as the database. It was dropped before launch for a Render web service and Neon Postgres, both on free plans. Compared with that plan, there is no server to maintain and no build competing for the shared droplet's memory, and there's no Supabase free project that pauses after a week idle and keeps no backups. Neon branches also give local development its own database, separate from `production`. The cost is the free plan's limits: the service sleeps when idle, can't run a pre-deploy command (so the image migrates on start), and has nothing to run the scheduler. Receipt photos go to Cloudflare R2 because Render's disk is wiped on every deploy. See [`deployment.md`](deployment.md).

**Rebuild rather than refactor.**
The original app at `payup.devcorestudios.com` was rebuilt from scratch in this repository to follow current practices for architecture, security, testing, and deployment. The rebuild replaced it in November 2026.

**Stack: Laravel 13 + Inertia v3 + React 19.**
Server-driven SPA, no separate API needed for the web client. See [`architecture.md`](architecture.md).

**Web and API stay separate surfaces.**
Inertia serves the web SPA; a future versioned JSON API serves mobile and MCP clients. Both call the same actions. Business logic goes in actions from day one so this stays cheap.

**A payment method's row links straight to the provider, pre-filled, wherever a payer can see it — Venmo, Cash App, and PayPal.me only.**
Every page a payer reaches (the private preview, a `PreviewLink`, a `PaymentRequest`) wraps a payment-method row in a link built by `buildPaymentLink()` (`resources/js/lib/payment-links.ts`), computed client-side from the method's `provider`, `handle`, the page's amount, and (where the provider supports it) a note — nothing is persisted. Formats, confirmed by web search since Venmo's own docs site refused to be fetched directly (blog posts and forum threads, not an official API — Venmo's is explicitly undocumented):

| Provider | Link | Note support |
| --- | --- | --- |
| Venmo | `https://venmo.com/{handle}?txn=pay&amount={amount}&note={note}` | yes |
| Cash App | `https://cash.app/${handle}/{amount}` | no |
| PayPal.me | `https://paypal.me/{handle}/{amount}` | no |
| Zelle | — no link | n/a |
| Other | — no link | n/a |

Three choices worth recording:
- **A web URL, not an app URI scheme (`venmo://...`).** The web form degrades gracefully — opens the app via universal link where one is registered, falls back to the provider's own site otherwise, and works identically on desktop. A bare `venmo://` link just fails silently wherever the app isn't installed.
- **Zelle has no link at all**, not a broken one. Zelle isn't a standalone service with its own namespace of handles; it's embedded per-bank, so there is no universal "pay this person" URL to construct. `Other` is excluded for the same reason from the opposite direction: it isn't one provider, so there's nothing to build a format for.
- **An ambiguous handle is left as plain text, never guessed at.** `buildPaymentLink()` returns `null` (no link, row renders as before) if the amount is zero, the provider is unsupported, or the handle looks like a pasted URL or contains whitespace. It does strip one leading `@`/`$`, since that's how people commonly write their own handle regardless of the provider's own convention.

## Open

**How should a bill-level modifier, tax or tip be assigned to specific people?**
Yes, eventually — kept in the backlog as [#28](https://github.com/ShaneRich5/payup/issues/28), bumped if another ticket needs it. The delivery fee belongs to whoever ordered delivery; the promo code was the organizer's. Until then the default stays: everything bill-level is spread proportionally to each person's items. The open part is the design — the goal is very flexible splitting of items, fees, discounts and general adjustments, and no shape has been settled yet. Adding it means a column or a join table on `bill_modifiers`, and a decision about what happens to the proportional share of everything else.

**Which OCR model, and is it accurate enough?**
Claude through the Laravel AI SDK is wired up. Its accuracy, cost per scan and latency on real receipts still need a manual pass (`ANTHROPIC_OCR_MODEL` makes the model a config change). Sits behind an adapter interface so the choice is reversible. — [issue #6](https://github.com/ShaneRich5/payup/issues/6)

**Keep the `devcorestudios.com` subdomain?**
Or move the relaunch to a fresh deployment target.

**How far to design for the Merchant use case up front?**
The long-term business angle (one shareable link/QR replacing a wall of provider QR codes) is structurally similar to consumer splits. The question is how much to build toward it now versus keeping v1 strictly consumer-focused without painting into a corner. — [issue #17](https://github.com/ShaneRich5/payup/issues/17)

**Who can be the payee on a request?**
Today it would always be the bill's owner, but one person often covers drinks while another covers food. — [issue #25](https://github.com/ShaneRich5/payup/issues/25)

**Are payment methods purely self-reported, or does Payup verify any of them against the provider?**
