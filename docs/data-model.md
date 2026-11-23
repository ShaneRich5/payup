# Data model

This follows the design worked out in earlier planning (recovered from old notes and reconciled against the current migrations — see [`decisions.md`](decisions.md) for why it replaced the first pass at this schema).

**Bills are aggregate-oriented.** A `Bill` owns its items and stores its own finalized totals (`subtotal_cents`, `tax_cents`, `tip_cents`, `total_cents`) rather than deriving them on every read. The totals are recalculated and re-saved on every write, so a bill's own columns are always the current, authoritative amount — there is no separate "recompute on render" step.

**People are reusable, not per-bill.** A `Recipient` belongs to the user who owns the address book, not to any one bill. The same "Alex" is reused across every bill that user creates, via a pivot (`bill_recipient`). See [`decisions.md`](decisions.md) for why this replaced a per-bill `Participant` row.

**Every table uses a ULID primary key**, including `users`. Bill-domain ids travel in URLs and shared links, so this is a real privacy requirement there; for `users` it's a consistency choice, since no user id is ever exposed in a URL. See [`decisions.md`](decisions.md).

## ERD

```mermaid
erDiagram
    USER ||--o{ BILL : owns
    USER ||--o{ RECIPIENT : owns
    USER ||--o{ PAYMENT_METHOD : "can receive money via"
    USER ||--o{ PREVIEW_LINK : shares

    BILL ||--o{ BILL_ITEM : contains
    BILL ||--o{ BILL_MODIFIER : "is adjusted by"
    BILL }o--o{ RECIPIENT : "is split between"

    BILL_ITEM ||--o{ BILL_ITEM_MODIFIER : has
    BILL_ITEM ||--o{ BILL_ITEM_SPLIT : "is assigned via"
    RECIPIENT ||--o{ BILL_ITEM_SPLIT : "is assigned"

    BILL ||--o{ PAYMENT_REQUEST : generates
    RECIPIENT ||--o{ PAYMENT_REQUEST : receives
    USER ||--o{ PAYMENT_REQUEST : owns

    PAYMENT_REQUEST ||--o{ PAYMENT_REQUEST_PAYMENT : "is paid by"
    PAYMENT_REQUEST ||--o{ PAYMENT_REQUEST_REMINDER : has
    PAYMENT_REQUEST ||--o{ PAYMENT_REQUEST_EVENT : records
    PAYMENT_REQUEST_REMINDER ||--o{ PAYMENT_REQUEST_EVENT : produces

    USER {
        ulid id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
    }

    BILL {
        ulid id PK
        ulid owner_id FK
        string title
        date occurred_on
        string currency
        int subtotal_cents "stored, recalculated on write"
        int tax_cents
        int tip_cents
        int total_cents "stored, recalculated on write"
        string receipt_path "nullable, the scanned photo"
    }

    BILL_ITEM {
        ulid id PK
        ulid bill_id FK
        string description
        int quantity
        int unit_price_cents
        int total_cents
        int sort_order
    }

    BILL_ITEM_MODIFIER {
        ulid id PK
        ulid bill_item_id FK
        string description "e.g. extra cheese"
        int amount_cents
    }

    BILL_MODIFIER {
        ulid id PK
        ulid bill_id FK
        string name "e.g. delivery fee"
        string calculation_type "fixed, percentage"
        string operation "add, subtract"
        string stage_applied_to "pre_total, post_total"
        decimal value "as entered: dollars or a rate"
        int amount_cents "resolved, signed, recalculated on write"
        int sort_order
    }

    RECIPIENT {
        ulid id PK
        ulid owner_id FK
        bool is_self "the owner themselves, at most one per owner"
        string name
        string email "nullable"
        string phone "nullable"
    }

    BILL_ITEM_SPLIT {
        ulid id PK
        ulid bill_item_id FK
        ulid recipient_id FK
        int amount_cents "explicit, resolved amount"
        int shares "nullable, the weight it was resolved from; display only"
    }

    PAYMENT_METHOD {
        ulid id PK
        ulid user_id FK
        string provider "venmo, paypal, cashapp, zelle"
        string handle "public handle or link, never a credential"
        string label
        int position
        bool is_default
    }

    PREVIEW_LINK {
        ulid id PK
        ulid user_id FK
        string token UK "high-entropy, separate from id"
        int amount_cents
        string description "nullable"
    }

    PAYMENT_REQUEST {
        ulid id PK
        ulid bill_id FK
        ulid recipient_id FK "who is being asked"
        ulid owner_id FK "who collects"
        string token UK "high-entropy, not the id"
        int amount_cents "frozen when sent"
        string currency
        string status "sent, viewed, reported_paid, partially_paid, paid, cancelled"
        string payment_method "nullable, how the final payment came"
        timestamp sent_at
        timestamp viewed_at "nullable"
        timestamp reported_paid_at "nullable, payer said they paid"
        string reported_payment_method "nullable"
        timestamp paid_at "nullable"
    }

    PAYMENT_REQUEST_PAYMENT {
        ulid id PK
        ulid payment_request_id FK
        int amount_cents "recorded as received"
        string payment_method "nullable"
    }

    PAYMENT_REQUEST_REMINDER {
        ulid id PK
        ulid payment_request_id FK
        string channel "email, manual (sms later)"
        string status "sent, delivered, failed"
        string external_id "nullable, the provider's message id"
        timestamp sent_at
        timestamp delivered_at "nullable"
    }

    PAYMENT_REQUEST_EVENT {
        ulid id PK
        ulid payment_request_id FK
        ulid reminder_id FK "nullable"
        string type "created, viewed, reported_paid, report_dismissed, payment_recorded, marked_paid, cancelled, reminder_sent"
        string actor "owner, payer, system"
        string ip_address "nullable, payer events only, scrubbed after 90 days"
        string user_agent "nullable, same"
        json metadata "nullable"
    }
```

## Entities

### User

An account holder. Owns bills, owns a reusable address book of recipients, and owns payment methods.

### Bill

The central aggregate for a split. Holds the receipt photo (if scanned), a title, date, currency, and the finalized money columns.

**Totals are stored, not derived.** `subtotal_cents` and `total_cents` are real columns, recalculated and saved by `Bill::recalculateTotals()` on every write that touches items, modifiers, tax, or tip. That method is also the one place a percentage becomes money: it resolves and saves each `BillModifier.amount_cents` on the way past. This differs from the first pass at this schema, which derived the subtotal on every read — see [`decisions.md`](decisions.md) for why stored totals won out. Every write path that touches items must call `recalculateTotals()` before saving, or the bill's own columns silently disagree with its items.

`receipt_path` is a nullable path to the scanned photo, not a separate table. A bill has one receipt image; there is no versioning or receipt history in the MVP. This name is scoped to the photo. It is a different thing from a payment receipt, which this schema does not have as a separate entity — see PaymentRequest below.

The photo lives on a private disk (`config('filesystems.receipts_disk')`, `RECEIPTS_DISK`: `local` in development, the `r2` disk in production), under `receipts/{user id}/`. It is never linked publicly: the owner's browser loads it through `GET /bills/{bill}/receipt`, which checks `BillPolicy::view`. A bill can also be rescanned from its stored photo (`POST /bills/{bill}/receipt/rescan`, `BillPolicy::update`, so not while it is locked). A rescan returns suggestions and changes nothing until the owner saves the form. Deleting an account deletes its `receipts/{user id}/` folder. There is no bill deletion yet; when it arrives, it must delete the photo too.

### ReceiptUpload

A scanned photo waiting for its bill. Scanning happens before the bill exists, so `POST /receipt-scans` stores the photo, creates a `ReceiptUpload` (`user_id`, `path`) and returns its id with the suggestions. Saving the bill with that `receipt_upload_id` moves the path onto `bills.receipt_path` and deletes the row (`CreateBill`). Only the uploader can attach or rescan it (`ReceiptUploadPolicy`, 404 for anyone else). Uploads never attached are pruned after a day, file included, by the scheduled `model:prune`.

### BillItem

One item on a bill — description, quantity, unit price, and a stored `total_cents` (`quantity * unit_price_cents`). Created by OCR or entered manually. `sort_order` is the order the owner entered the items in, and is how they are always listed.

Editing a bill matches items up by id (`UpdateBill`): an item whose id belongs to the bill is updated in place and keeps its splits, an item submitted without one (or with an id that isn't on this bill) is created new, and an item left out is deleted along with its splits. If an edit changes an item's total, its splits are re-resolved — see BillItemSplit below.

### BillItemModifier

An addition or adjustment to one specific item — extra cheese, a size upgrade, an item-specific discount. Modeled separately from `BillItem` rather than as nullable columns on it, because different modifiers need different shapes and a bill item shouldn't carry columns that are empty for every item without one.

`amount_cents` is a single signed value rather than a magnitude plus a type: a positive amount is an addition, a negative one is a discount. Entered and displayed as a signed dollar amount (`"1.50"` or `"-3.00"`).

`BillItem::recalculateTotal()` folds modifiers into the item's own stored `total_cents` (`unit_price_cents * quantity + sum(modifiers.amount_cents)`), mirroring `Bill::recalculateTotals()` one level down — the same "stored, not derived, so every write path must remember to recalculate" tradeoff applies here too. Modifiers are entered as part of the item in the bill form and replaced wholesale on every create/update, because nothing references a modifier's identity. An item that survives an edit keeps its own row; only its modifiers are recreated.

This replaces the earlier, more general `Adjustment` entity, which modeled tax/tip/discount at the bill level with a configurable allocation strategy (proportional / equal / assigned). Tax and tip turned out not to need that: they're already stored directly on `Bill` as flat amounts entered once, not allocated per person. A discount or upcharge that belongs to one person's order is a modifier on their item, not a bill-level rule — so the generic allocation-strategy machinery was dropped in favor of this narrower, item-scoped shape.

A bill-level discount or fee, which does need allocating, is a `BillModifier` instead — see below. The two are deliberately separate: an item modifier follows the item (and therefore whoever is assigned it), while a bill modifier changes what the whole table owes.

### BillModifier

A calculation instruction that applies to the whole bill — a promo discount, a delivery fee, a large-party gratuity, a service charge. A `BillModifier` is not a finalized amount typed in by hand; it is the rule the total was produced by, which is why the table is named for modifiers rather than adjustments.

**Direction is explicit, not a sign.** `operation` (`add` / `subtract`) sits alongside `calculation_type` (`fixed` / `percentage`), both backed PHP enums. This is the opposite of the choice made one level down for `BillItemModifier.amount_cents`, deliberately: an item modifier is always money, where a leading minus reads unambiguously as a discount, while `value: -10` on a percentage modifier reads as neither clearly "10% off" nor "-10% added". Splitting direction out also lets the UI show a discount as a positive number the owner typed, next to a picker, rather than asking them to remember a sign.

**`value` is the number as entered; `amount_cents` is what it came to.** For a `fixed` modifier `value` is dollars; for a `percentage` it is a rate (up to four decimal places, so `8.1250%` survives). `amount_cents` is the signed integer cents the modifier resolved to, recalculated and saved by `Bill::recalculateTotals()`. Nothing downstream — the receipt view, the allocator, an eventual payment request — ever re-evaluates a percentage; they read the resolved cents. This keeps the "money is integer cents" rule intact: `value` is input, `amount_cents` is money.

**Two stages, each measured against a fixed base.** `stage_applied_to` is `pre_total` (measured against the item subtotal) or `post_total` (measured against the pre-total, i.e. the subtotal after the pre-total modifiers). A percentage is **never** measured against a running total, so two post-total percentages don't compound with each other and reordering them can't change the answer — a 20% gratuity and an 8% service charge on a $100 pre-total are $20 and $8, not $20 and $8.64. `sort_order` therefore controls display order and nothing else; it is preserved so a receipt lists adjustments the way the owner entered them. See [`split-math.md`](split-math.md) for the full order of operations.

**Tax and tip stay dedicated columns on `Bill`.** They could be expressed as post-total modifiers, and consistency argues for it, but they are the two adjustments that are always present, always entered as flat amounts off a real receipt, and needed as their own figures for display and reporting. They are applied at the post-total stage alongside post-total modifiers, and because post-total percentages are measured against the pre-total rather than a running total, a gratuity is computed pre-tax — which is the ordinary restaurant rule. See [`decisions.md`](decisions.md) for what folding them in would cost.

Modifiers are replaced wholesale on every create/update along with items, for the same reason: nothing references a modifier's identity yet.

### Recipient

Someone who may owe money on a bill. **Deliberately not a `User`** — a recipient never needs to register, confirm a password, or manage a login. `Recipient` belongs to the `User` who created it (`owner_id`) and is reused across that owner's bills.

Recipients are looked up by name when added to a bill: if the owner already has a "Alex", that row is reused rather than duplicated (`firstOrCreate` on `owner_id` + `name`). Adding the same name to the same bill twice is rejected; the same name across two different bills is exactly the point.

Removing a recipient from a bill (`BillRecipientController::destroy()`) detaches the pivot row — it does **not** delete the `Recipient`. They stay in the owner's address book for the next bill. The address book itself is managed at **People** (`/recipients`, `RecipientController`) — a standalone page independent of any one bill, where a recipient can be added without attaching them to a bill yet, edited, or deleted outright. Deleting a `Recipient` there detaches it from every bill it was on (cascade) — different from removing it from one bill. Deleting the owning `User` cascades and removes their recipients, since an address book with no owner is meaningless.

Editing a recipient's name at `/recipients` does **not** rewrite their `display_name`-equivalent on bills they're already on, because there is no separate snapshot — `Recipient.name` is read live everywhere it's shown. A rename is retroactive on every past bill. This is a real tradeoff against the immutability principle used elsewhere in this schema (frozen payment-request amounts, immutable receipts); revisit if editing history ever needs to stay stable.

**The owner can be a recipient of their own bill.** One recipient per owner may have `is_self` set (a partial unique index enforces at most one). It's created the first time the owner taps **Add me** on a bill (`User::selfRecipient()`, `AddOwnerToBill`), named after the user — with " (you)" appended if they already saved someone under exactly that name — and reused on every later bill. Its share is part of the allocation, so the bill balances with the owner's own dishes on it, but `SendPaymentRequests` never sends it a request; the bill page shows it as **Your share**. It's left out of the **People** address book, since it isn't someone the owner manages. See [`decisions.md`](decisions.md).

This directly replaces the earlier `Participant` model, where a fresh row was created per bill and the same person had to be re-typed every time. See [`decisions.md`](decisions.md) and the now-closed [issue #24](https://github.com/ShaneRich5/payup/issues/24).

### bill_recipient (pivot)

Who is splitting a bill, before any item has been assigned to them — a bill's guest list. A plain `belongsToMany` pivot with no extra columns and no ULID primary key of its own (pivots don't need one; `attach()`/`detach()` operate on the compound key).

### BillItemSplit

The amount of one `BillItem` assigned to one `Recipient`, stored as an **explicit, resolved `amount_cents`** rather than a percentage or a share count. `shares` records the weight the amount was resolved from (1 for an even split, the weight for a split by shares, null for an exact amount) so the assignment screen can show "2 shares" again; it is never used to re-derive `amount_cents`. An item can be split between several people (the shared-appetizer case), so this is a table rather than a nullable `recipient_id` column on `bill_items`.

This replaces the earlier `LineItemAssignment` design, which stored `shares` (e.g. "2 of 3 shares to this person") and re-derived the actual amount on every read. Storing the resolved amount instead means:

- Rounding is resolved once, when the split is made, not recomputed on every render.
- The result is auditable — the number in the database is the number that was actually agreed to.
- Historical splits never silently change if the rounding algorithm is later adjusted.

**Assignment is replaced wholesale, in one of three modes.** Splits are made at **Assign items** (`/bills/{bill}/splits`, `BillItemSplitController`, via the `AssignBillItem` action) — pick a person, tap the items that were theirs. Every change deletes that item's splits and recreates them:

- **Even** (the one-tap default): the item's `total_cents` runs through `AllocateBillTotal::allocate()` with equal weights.
- **By shares**: the same allocator with integer weights, so "Alex had two of the three slices" is 2:1. A share of 0 leaves that person off the item.
- **Exact amounts**: the cents the owner typed. They may add up to less than the item — the shortfall is the owner's, like an unassigned item — but never more (refused at validation).

Even and shares always sum to exactly the item's total (see [`split-math.md`](split-math.md)). A tap on an item split by shares keeps everyone else's weights; a tap on an item with exact amounts opens the editor instead, since there's no honest way to re-divide typed amounts.

**Assignment is scoped to the bill's guest list.** Only a `Recipient` already on `bill_recipient` can be assigned an item; taking someone off a bill deletes their splits on it (`BillRecipientController::destroy()`), since leaving them behind would strand that cost where no one's share includes it. Editing a bill keeps its splits: items are updated in place (see BillItem above), and an item's splits are only touched when an edit changes its total. Even and by-shares splits are then re-run with the same weights, so they still sum to the new total; exact amounts are kept while they still fit inside it and cleared once they don't, since there's no honest way to re-divide typed amounts. Deleting an item deletes its splits, which cascade off it.

**An item assigned to nobody is the owner's**, and so is whatever an exact-amount split left over (`Bill::unassignedCents()`). Nothing requires a bill to be fully assigned; the unassigned remainder is shown on both the bill page and the assignment page as what the owner is covering, rather than blocking sends. See [`decisions.md`](decisions.md).

### PaymentMethod

A user's info for **receiving** money — a `PaymentProvider` (a closed set: Venmo, PayPal.me, Cash App, Zelle, Other), a public handle or link, an optional display label, an ordering `position`, and one `is_default` flag per user. A user can have many; managed at **Payment methods** (`/payment-methods`), a primary nav destination rather than a settings page — see [`decisions.md`](decisions.md).

This is not a credential. It is the equivalent of "here's my Venmo." It is still personal data, so the owner's methods reach exactly two kinds of visitor: someone holding a link to a request that is still open, or someone holding a preview link the owner minted. Once a request is paid or cancelled, its link stops publishing them, and a revoked preview link 404s. No signed-in page or API resource returns another user's methods. `PaymentMethodVisibilityTest` pins this down ([#11](https://github.com/ShaneRich5/payup/issues/11)).

The first payment method a user adds becomes their default automatically — a payer needs at least one method to see on a shared bill, so leaving a brand-new account with no default serves no one. `PaymentMethod::markAsDefault()` demotes any other default inside a transaction, so a user is never left with two defaults or briefly none. Deleting the default does **not** auto-promote another; the user is left to choose one explicitly rather than have the app guess which of their remaining methods they'd prefer.

This is the one entity this schema keeps that the earlier reconstructed notes didn't have — those stored a single `payment_method` string directly on each payment request. A dedicated table lets one owner list every provider they accept once, rather than re-entering "Venmo: @shane" on every request they send.

**`handle` doubles as the input to a deep link.** On every page a payer sees a `PaymentMethod` (the preview, a `PreviewLink`, a `PaymentRequest`), Venmo/PayPal.me/Cash App rows are wrapped in a link that opens the provider with the amount (and, where supported, a note) pre-filled — built client-side by `buildPaymentLink()` (`resources/js/lib/payment-links.ts`), never stored. Zelle and `Other` have no such link (no universal Zelle deep link exists; `Other` isn't one provider) and always render as plain text. See [`decisions.md`](decisions.md) for the provider URL formats and why a `handle` that looks like a pasted URL or contains whitespace is left untouched instead of rewritten.

**Preview** (`/payment-methods/preview`) is a private, authenticated view of what the eventual public `PaymentRequest` page ([issue #25](https://github.com/ShaneRich5/payup/issues/25)) will look like, using the owner's real payment methods against a placeholder amount and description they can edit live. No `PaymentRequest` row exists yet — this reads only from `PaymentMethod`, so it works before any bill or request has ever been created. See [`decisions.md`](decisions.md).

### PreviewLink

A shareable, unauthenticated snapshot of the preview mock: an `amount_cents`, an optional `description`, and the `User` who created it, at a public link (`/preview/{token}`). Created by the owner from whatever is currently in the preview's amount/description fields; each share creates a new row, so an owner can have many live links at once, each for a different amount.

**Deliberately not a `PaymentRequest`.** There is no recipient, no status, no reminders, no event history — it is a rehearsal, not a real ask for money. The two entities will look similar on screen but serve different jobs; see [`decisions.md`](decisions.md) for why the earlier note about not reusing this route's markup was about access control, and this is the entity-level version of the same boundary.

**`token` is separate from the ULID, same reasoning as the planned `PaymentRequest.token`.** This page is opened by people with no account, so the link is the only thing protecting it, and a ULID is time-ordered — guessable in a way a random 40-character token is not. Generated on create with a uniqueness retry loop (collision odds are negligible, but the guard is cheap).

**Revoking is deleting.** There is no `cancelled` status to track; `PreviewLinkController::destroy()` deletes the row, and the public page 404s on the next request. An owner can have many links and revoke them individually.

### PaymentRequest

A tracked ask: "you owe this much for this bill, here is how to pay me." At most one *live* (non-cancelled) request per recipient per bill, enforced by a partial unique index; created when the bill's owner sends requests for a bill (**Send payment requests** on the bill page).

**Each recipient is asked for what they were assigned.** `SendPaymentRequests` sums each recipient's `BillItemSplit` rows for their item total, then lets `AllocateBillTotal::handle()` layer the bill-level pool (both modifier stages, tax, tip) on top in proportion to that total — so someone who ordered twice as much pays twice as much of the tip. Items nobody was assigned are not billed to anyone; the owner covers them.

**The whole bill is allocated on every send**, across everyone with items (the owner's own entry included), and only then are requests created for the people who lack a live one. Allocating just the people in the current batch would hand each batch the entire pool again and charge tax, tip and fees twice ([#48](https://github.com/ShaneRich5/payup/issues/48)). Because a bill with live requests is locked, the allocation can't have moved since the earlier requests went out, so the batches always add up.

**A recipient with nothing assigned is skipped, not sent a $0 request.** A live request blocks a second one for that pair, so a $0 row would have to be cancelled before that person could be billed properly. Skipping them costs nothing.

**The amount is frozen when the request is sent**, copied from that recipient's share at that moment. See [`split-math.md`](split-math.md). What someone was already asked for never silently changes underneath them: **a bill with any live request is locked** (`BillPolicy::update`) — items, modifiers, tax, tip, who's on the bill and who was assigned what all refuse changes, paid requests included. To correct a bill, the owner cancels its requests, which unlocks it, edits, and sends again.

**A cancelled request can be reissued.** Cancelling frees the (bill, recipient) pair; the next send creates a fresh request with a new token, and the cancelled row stays as history.

**`token` is a separate high-entropy value, not the row's id**, generated by the same `GeneratesShareToken` trait `PreviewLink` uses. The request is opened by people with no account, so the link is the only thing protecting the page. ULIDs are time-ordered, which makes two requests created moments apart similar enough to be worth guessing at — fine behind auth, not fine for a public link.

**Status starts at `sent`, not `pending`.** There is no notification channel yet ([issue #19](https://github.com/ShaneRich5/payup/issues/19)) — the app's job ends at making the link exist and work, and the owner sends it themselves outside the app (text, copy-paste). `pending` would describe a state this app never actually has. `viewed` is set the first time the public page loads, and only advances from `sent` — visiting a later request's page doesn't regress its status. `reported_paid` is the payer tapping **I've paid** on the public page (optionally naming one of the owner's providers): a claim, never proof, so it can't make a request `paid` on its own. The owner either confirms it (recording the payment) or dismisses it, which puts the request back to whatever its own evidence says (`partially_paid`, `viewed` or `sent` — `PaymentRequest::statusFromPayments()`). Requests never expire, so there is no expired state.

**Payments are recorded, not processed.** `PaymentRequestPayment` rows are amounts the owner says they received — "$20 now, the rest Friday" — and status follows their sum: some received is `partially_paid`, the whole frozen `amount_cents` is `paid` (with `paid_at` and the final `payment_method`). `MarkPaymentRequestPaid` records whatever is still owed when no amount is given, rejects overpaying, and clears any pending payer report. A request with money recorded against it can't be cancelled, since a reissue would ask for the full amount again. This is bookkeeping, not the payments ledger [`decisions.md`](decisions.md) defers until Payup integrates a provider: no transaction ids, refunds or reconciliation.

**Cancelling is a status change, not a delete — unlike `PreviewLink`.** `PaymentRequest::cancel()` sets `status = Cancelled` and keeps the row; the public page still loads and shows a cancelled state rather than 404ing. A `PreviewLink` is a rehearsal with no history value, so revoking it deletes the row outright. A `PaymentRequest` represents something that was actually asked for, so a bill's history should still show that it happened and was called off.

A request always belongs to a bill today. The eventual merchant case (a business asking for money with no bill behind it) is the same entity with a nullable `bill_id`. See [issue #17](https://github.com/ShaneRich5/payup/issues/17).

### PaymentRequestPayment

One amount the owner recorded as received against a request, with an optional method. See "Payments are recorded, not processed" above.

### PaymentRequestReminder

One nudge to a payer about a request, on one channel: `email` (Payup emails the recipient their pay link via a Laravel notification — needs an email on the recipient, at most once a day per request) or `manual` (the owner copied a ready-made message from `PaymentRequest::reminderMessage()` to paste into the chat; the row records that they did). `sms` is reserved. `external_id` and `delivered_at` wait on a mail provider's message id and delivery webhook; production still uses the log mailer. A request may have many reminders; paid and cancelled ones are never reminded. The organizer's side is a weekly digest (`payup:send-outstanding-request-digests`, Mondays) of their requests outstanding for more than three days — one line per request, never a per-person total — which they can turn off (`users.wants_request_digest`, Settings › Notifications).

### PaymentRequestEvent

A single activity log for a payment request — `created`, `viewed`, `reported_paid`, `report_dismissed`, `payment_recorded`, `marked_paid`, `cancelled`, `reminder_sent` — written by the actions that change a request (`SendPaymentRequests`, `RecordPaymentRequestView`, `ReportPaymentRequestPaid`, `DismissPaymentReport`, `MarkPaymentRequestPaid`, `CancelPaymentRequest`, `SendPaymentRequestReminder`), each with an `actor` (owner, payer, system). `metadata` (JSON) carries what a given type needs (a method, an amount, a channel). Repeat views within an hour are one visit, not a new row. The current, queryable state stays on `PaymentRequest.status`.

The owner sees each request's timeline on the bill page and the requests list; the payer never does. `ip_address` and `user_agent` are only recorded on events the payer causes on the public page, and `payup:scrub-payment-request-events` (daily) clears them after 90 days — the entry itself stays.

### Merchant (future)

A business account, structurally similar to `User`, with its own payment methods and a single shareable public link/QR exposing all of them at once. Not in the MVP. See [issue #17](https://github.com/ShaneRich5/payup/issues/17).

## Open questions

- Should a bill modifier, tax or tip ever be assignable to specific recipients instead of allocated proportionally (a delivery fee paid entirely by the person who ordered delivery)? Yes eventually — in the backlog as [#28](https://github.com/ShaneRich5/payup/issues/28). Proportional is the default until then; a manual override would need a column, or a join table, that does not exist yet.
- Should `sort_order` be exposed in the UI at all? Because each stage resolves against a fixed base, reordering modifiers never changes a total — so the control would be purely cosmetic.
- Who can be the payee on a request — always the bill's owner, or could different recipients pay different people on the same bill? Always the owner today (`SendPaymentRequests` hardcodes it).
- Are payment methods purely self-reported, or does Payup verify any of them against the provider?
- Should renaming a `Recipient` at `/recipients` be retroactive on bills they're already on, or should a bill snapshot the name at the time they were added (matching the immutability pattern used for payment requests and receipts elsewhere in this schema)? Live rename is what's built today.

Tracked in [`decisions.md`](decisions.md).
