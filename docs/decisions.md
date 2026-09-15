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
Whether a payment request has been paid lives on `PaymentRequest.status` (`pending` → `sent` → `viewed` → `partially_paid` / `paid`, or `cancelled` / `expired`), not a dedicated `Receipt`/`Payment` table. This reverses an earlier decision in this file ("receipts are immutable") from the first schema, which introduced an immutable payment-proof entity before there was any payment processing to justify it. A real payments ledger is worth adding once Payup integrates a provider (Stripe, ACH) and needs transaction ids, refunds, and reconciliation — not before. See [`data-model.md`](data-model.md).

**A bill's totals are stored columns, recalculated on write — not derived on read.**
This is the opposite of an earlier decision in this file. `subtotal_cents` and `total_cents` live directly on `Bill` and are recalculated by `Bill::recalculateTotals()` every time items, tax, or tip change, then saved. The tradeoff is explicit: every write path that touches a bill's items has to remember to call `recalculateTotals()`, or the stored total silently disagrees with the items. In exchange, a bill's own row is always a complete, queryable snapshot — the index page can list totals without loading every bill's items, and a `PaymentRequest`'s frozen `amount_cents` has something stable to be a snapshot _of_.

**OCR is best-effort and required for the MVP.**
Accuracy is explicitly _not_ expected to be high. Manual correction is a normal step in the flow, not a fallback for rare failures. The UX must make correcting items fast.

**No per-item OCR confidence scoring in the MVP.**
All extracted items are presented identically and are equally editable. Possible later enhancement.

**Every table uses a ULID primary key, including `users`.**
Bill, bill item, and recipient ids appear in URLs and shared split links, so a sequential integer would let anyone enumerate other people's bills and read the total count off the newest id — that part is a real security argument. `users.id` never appears in a URL, so switching it was a consistency choice, not a security one: every foreign key in the schema (`sessions.user_id`, `passkeys.user_id`, `bills.owner_id`, `recipients.owner_id`) now has a matching type on both sides, and there's one id format to reason about instead of two. `User` uses Laravel's `HasUlids` trait like every other model in the domain; Fortify, passkeys, and sessions needed no changes beyond the column type, since none of them assume an integer id.

ULIDs are used rather than UUIDv4 because they sort lexicographically by creation time, so `order by id` stays meaningful and index locality stays reasonable.

Routes constrain bill-domain parameters with `whereUlid()`, so a guessed integer never reaches a query. The `bill_recipient` pivot table has no primary key of its own — pivots don't need one. `passkeys.id` was left as a plain auto-incrementing integer; it's never referenced by anything outside its own table and carries no such tradeoff either way.

**Money is stored as integer cents, never a float.**
`0.1 + 0.2 != 0.3`, and a bill is not the place to discover that. Dollars are converted to cents at the HTTP boundary: validation caps prices at two decimal places, and the form request narrows the payload into a typed shape before any action sees it, so the action never receives loose request data — which is also what lets the same action eventually serve a mobile or MCP client.

**A recipient is reusable across bills; it never becomes a `User`.**
`Recipient` has no link to `User` at all — not even a nullable one. A recipient is a name (plus optional email/phone) owned by the bill owner's address book, attached to as many bills as that owner likes via the `bill_recipient` pivot. Removing someone from a bill detaches the pivot row; it never deletes the `Recipient`, so they're still there for the next bill.

This replaces the first schema's `Participant`, which was a per-bill row with a nullable `user_id`, auto-created for the bill's organizer, and required retyping every guest on every bill. Notably, **the bill's owner is no longer automatically added as a recipient of their own bill** — that behavior existed for `Participant` and was not carried over, since a `Recipient` now represents someone being asked to pay, and the owner is the one collecting. If the owner also owes a share (e.g. splitting evenly including themselves), that needs its own recipient row like anyone else, or a different mechanism — currently undecided (see Open).

**A payment request's amount is frozen at send time; the bill's totals are not.**
`Bill.total_cents` is recalculated live whenever the bill changes. A `PaymentRequest` is a claim made at a point in time, so it snapshots `amount_cents` when sent — correcting a bill afterwards must not silently change what someone was already asked for. A stale request is cancelled and reissued rather than edited. Its public link uses a high-entropy `token` rather than the row's ULID, because ULIDs are time-ordered and the link is the only thing protecting a page that people open without an account.

**A bill item's splits store resolved amounts, not shares.**
`BillItemSplit.amount_cents` is the actual number of cents assigned, decided once when the split is made. This replaces an earlier `shares`-based design (`LineItemAssignment`, "2 of 3 shares to this person") that re-derived the dollar amount on every read using a largest-remainder rounding algorithm. Storing the resolved amount means rounding is settled once and the number in the database is auditable — it never silently changes if a rounding algorithm is later tweaked.

**A bill item's stored total includes its modifiers; a modifier's sign carries its meaning.**
`BillItemModifier.amount_cents` is one signed integer rather than a magnitude plus an `is_discount` type column — a positive amount adds to the item, a negative one discounts it, and every place that sums modifiers (`BillItem::recalculateTotal()`, the bill form's live subtotal) just adds them, with no branch on type. `BillItem.total_cents` includes its modifiers once summed in, so `Bill::recalculateTotals()` one level up doesn't need to know modifiers exist at all — it just sums `bill_items.total_cents` as it always has. Modifiers are entered as part of an item in the bill form and replaced wholesale with it on every save, same as items themselves and for the same reason (no identity is referenced yet).

**Recipients and payment methods are primary nav destinations, not settings.**
`Recipient` and `PaymentMethod` both share the same shape of problem: they're reusable entities with no natural home outside a specific bill or a buried settings page, so each got a standalone index page (`/recipients`, `/payment-methods`) and a spot in primary navigation — **Bills | People | Payment methods** — rather than living only inside a bill's show page or under Settings. `PaymentRequest`, once built, will need the same treatment (a cross-bill "requests I've sent" view), which is why the nav was built as a small shared list (`resources/js/lib/primary-nav.ts`) instead of duplicated markup — adding a fourth destination later is one array entry, not two rewritten components. Settings (profile/security/appearance) stays in the account menu; it's per-account configuration, not something a user navigates to as a destination.

**Primary nav is a header (desktop) and a bottom tab bar (mobile), not one shared component.**
At phone width there's no room for a logo, three nav links, and an avatar in one header row — something has to move. Below the `sm` breakpoint, the three destinations move to a fixed bottom tab bar instead of the header; above it, they sit inline in the header next to the logo. Both read from the same `primaryNavItems` array, so the two surfaces can't silently drift apart on which destinations exist or what their icons/labels are — only their layout differs.

**Payment providers are a closed enum; a user's first payment method becomes their default automatically.**
`PaymentProvider` is a backed PHP enum (Venmo, PayPal.me, Cash App, Zelle, Other) rather than a free string, so an unrecognized provider is a validation error instead of silent junk in the column — the tradeoff is a code change to add a new provider, which is rare and cheap compared to the app not knowing what "Zele" (typo) means. The first payment method a user adds is marked default without being asked, because a brand-new account with zero payment methods and no default serves no one once they share a bill. `PaymentMethod::markAsDefault()` demotes the previous default inside a transaction. Deleting the current default does not auto-promote another — an explicit choice is better than the app guessing.

**A payment method's owner is checked in the controller, not the route.**
`PaymentMethodController` uses implicit route model binding (any user's `PaymentMethod` resolves), then asserts `$paymentMethod->user_id === $request->user()->id` before acting, aborting with 404 rather than 403 — consistent with how a bill's ownership is checked elsewhere in this app. This existed before `BillPolicy` was deferred (see below); the two should likely be unified into policies at the same time.

**Editing a bill replaces its items wholesale.**
An update deletes the existing `BillItem` rows and inserts the submitted set, rather than matching them up by id. Nothing references a bill item yet, so no identity is worth preserving, and accepting ids from the client would mean guarding against ids belonging to someone else's bill. Revisit once item splits land ([issue #9](https://github.com/ShaneRich5/payup/issues/9)) — at that point item identity starts carrying meaning and a sync strategy is needed.

**Bill visibility is enforced by scoping the query, not by a policy — for now.**
A bill is resolved through the current user's own bills, so another person's bill is a 404 rather than a 403: you should not be able to learn that a bill exists. This belongs in a `BillPolicy` once bills become visible to their recipients and "may view" stops meaning "owns it". That will want an `app/Policies` directory, which does not exist yet.

**Rebuild rather than refactor.**
The live app at `payup.devcorestudios.com` is being rebuilt from scratch in this repository to follow current practices for architecture, security, testing, and deployment.

**Stack: Laravel 13 + Inertia v3 + React 19.**
Server-driven SPA, no separate API needed for the web client. See [`architecture.md`](architecture.md).

**Web and API stay separate surfaces.**
Inertia serves the web SPA; a future versioned JSON API serves mobile and MCP clients. Both call the same actions. Business logic goes in actions from day one so this stays cheap.

## Open

**How does tax/tip get divided among recipients?**
`tax_cents` and `tip_cents` are flat totals on the bill today. Nothing yet allocates a share of them into a recipient's `PaymentRequest.amount_cents`. Needs an answer before [#25](https://github.com/ShaneRich5/payup/issues/25) can compute what to ask each person for — likely proportional to each recipient's share of the item subtotal, but not yet decided.

**Does the bill's owner ever need to be a recipient of their own bill?**
Dropped along with `Participant`'s auto-added-organizer behavior. If the owner splits a bill evenly including themselves, something needs to represent that. Could be a `Recipient` row like anyone else, or handled entirely in the UI without a database row. Not yet decided.

**Which OCR provider?**
Needs evaluating on accuracy against real receipts, cost per scan, and integration effort. Sits behind an adapter interface so the choice is reversible. — [issue #6](https://github.com/ShaneRich5/payup/issues/6)

**Can a `BillItemSplit` intentionally exceed the item's total?**
E.g. someone covering part of a friend's share. Today the application doesn't yet validate the sum of a bill item's splits against its `total_cents` at all — this needs both a decision and enforcement. — [issue #9](https://github.com/ShaneRich5/payup/issues/9)

**Is there production data to migrate?**
Unknown whether the live app has real users. Determines whether this is a clean slate or a migration, and whether a data export / account deletion path is needed for privacy hygiene.

**Keep the `devcorestudios.com` subdomain?**
Or move the relaunch to a fresh deployment target.

**How far to design for the Merchant use case up front?**
The long-term business angle (one shareable link/QR replacing a wall of provider QR codes) is structurally similar to consumer splits. The question is how much to build toward it now versus keeping v1 strictly consumer-focused without painting into a corner. — [issue #17](https://github.com/ShaneRich5/payup/issues/17)

**Do payment requests expire by default, and what does an expired/cancelled link show?**
— [issue #25](https://github.com/ShaneRich5/payup/issues/25)

**Who can be the payee on a request?**
Today it would always be the bill's owner, but one person often covers drinks while another covers food. — [issue #25](https://github.com/ShaneRich5/payup/issues/25)

**Are payment methods purely self-reported, or does Payup verify any of them against the provider?**
