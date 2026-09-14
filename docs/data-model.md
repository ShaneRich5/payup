# Data model

Payup is **receipt-centric, not a ledger**. It never stores a running balance between two users. A bill produces a computed share per participant, and payments are recorded as immutable proof. If you find yourself adding a `balance` column, stop and reconsider.

Every entity in the bill domain uses a **ULID primary key**, because these ids travel in URLs and shared links. `users` keeps its auto-incrementing key — it is never addressed by id in a URL, and Fortify, passkeys, and sessions all hang off it. See [`decisions.md`](decisions.md).

## ERD

```mermaid
erDiagram
    USER ||--o{ PAYMENT_METHOD : "can receive money via"
    USER ||--o{ BILL : organizes
    USER ||--o{ PARTICIPANT : "may be linked to"

    BILL ||--o{ LINE_ITEM : contains
    BILL ||--o{ ADJUSTMENT : has
    BILL ||--o{ PARTICIPANT : includes
    BILL ||--o{ SPLIT : "computes into"

    LINE_ITEM ||--o{ LINE_ITEM_ASSIGNMENT : "is claimed via"
    PARTICIPANT ||--o{ LINE_ITEM_ASSIGNMENT : claims
    PARTICIPANT ||--|| SPLIT : "owes"
    ADJUSTMENT ||--o{ PARTICIPANT : "may target"

    SPLIT ||--o{ RECEIPT : "is settled by"
    PAYMENT_METHOD ||--o{ RECEIPT : "was paid via"

    USER {
        id id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
    }

    PAYMENT_METHOD {
        ulid id PK
        id user_id FK
        string provider "venmo, paypal, cashapp, zelle"
        string handle "public handle or link, never a credential"
        string label
        int position
        bool is_default
    }

    BILL {
        ulid id PK
        id organizer_user_id FK
        string merchant_name "free text for now"
        date occurred_on
        string currency
        string split_mode "equal, itemized, mixed"
        string receipt_image_path "nullable"
        timestamp finalized_at "nullable"
    }

    LINE_ITEM {
        ulid id PK
        ulid bill_id FK
        string name
        int quantity
        int unit_price_cents
        string source "ocr, manual"
    }

    ADJUSTMENT {
        ulid id PK
        ulid bill_id FK
        string type "tax, tip, discount, service_charge"
        int amount_cents "negative for discounts"
        string allocation_strategy "proportional, equal, assigned"
    }

    PARTICIPANT {
        ulid id PK
        ulid bill_id FK
        id user_id FK "nullable, set when they have an account"
        string display_name "always set"
    }

    LINE_ITEM_ASSIGNMENT {
        ulid id PK
        ulid line_item_id FK
        ulid participant_id FK
        int shares "for splitting one item across people"
    }

    SPLIT {
        ulid id PK
        ulid bill_id FK
        ulid participant_id FK
        int items_subtotal_cents
        int adjustments_cents
        int total_owed_cents
        timestamp computed_at
    }

    RECEIPT {
        ulid id PK
        ulid split_id FK
        ulid payer_participant_id FK
        id payee_user_id FK
        ulid payment_method_id FK "how they paid"
        int amount_cents
        string confirmation_reference "nullable"
        timestamp paid_at
    }
```

## Entities

### User

An account holder. Organizes bills, owns payment methods, and can be linked to participants across bills.

### PaymentMethod

A user's info for **receiving** money — provider plus a public handle or link, a display label, ordering, and a default flag. A user can have many.

This is not a credential. It is the equivalent of "here's my Venmo." It is still personal data: only participants of a bill may see the payee's methods.

### Bill

A split event. Holds the receipt image (if scanned), merchant name (free text for now), date, currency, the organizer, and the split mode.

The subtotal is **not** a column — it is summed from the line items on read. Storing it would give two sources of truth for the same number and invite drift the moment an item is edited.

Implemented so far: organizer, merchant name, date, currency. `split_mode` arrives with the split modes, `receipt_image_path` with OCR, and `finalized_at` with the shared split view.

### LineItem

One item on a bill — name, quantity, unit price. Created by OCR or entered manually. `source` records which, for debugging OCR quality, **not** to restrict editing: every item is freely editable regardless of source. There is no per-item confidence score in the MVP.

`source` is not a column yet — it only carries information once OCR exists, so it lands with [issue #6](https://github.com/ShaneRich5/payup/issues/6).

### Adjustment

Tax, tip, discount, or service charge on a bill, with an allocation strategy:

- `proportional` — allocated in proportion to each participant's item subtotal (the usual case for tax and tip)
- `equal` — divided evenly across all participants
- `assigned` — applied only to specific participants

Discounts are stored as negative `amount_cents` so allocation logic never needs to branch on sign.

### Participant

A person included in a bill's split. Guests are first-class — a bill must work when nobody else has an account.

`display_name` is **always** set, even when `user_id` points at an account. Reading a name never needs a join, and deleting an account (`user_id` becomes null) leaves the bill's history readable instead of anonymous.

A name must be unique within a bill, enforced by both a validation rule and a unique index, so a split can never contain two indistinguishable people. Names are trimmed before validation so " Alex " cannot slip past the check and then collide with the index.

The organizer is added as a participant when a bill is created, linked to their account. They can be removed if they only picked up the cheque.

Adding someone by email, and letting a guest claim their own row later, are not built. Only the organizer is ever linked to a `User` today.

A participant is per-bill and stays that way — item assignments, splits, and receipts all reference a person _on a specific bill_. Making the same people reusable across bills means adding a `contacts` layer above this, not a pivot beneath it. See [issue #24](https://github.com/ShaneRich5/payup/issues/24).

### LineItemAssignment

Links a line item to a participant, so a shared appetizer can be split across a subset of the group. `shares` allows uneven splits of one item (one person takes 2 shares of 3).

### Split

A participant's computed total for a bill: their assigned items plus their share of adjustments. **Derived and point-in-time**, not a mutable balance — it is recomputed when the bill changes and frozen once the bill is finalized.

### Receipt

Proof a split was actually paid: payer, payee, amount, which payment method was used, timestamp, and an optional confirmation reference.

**Immutable once recorded.** A correction is a new receipt, never an edit. A split may have multiple receipts (partial payments, or a correcting entry).

### Merchant (future)

A business account, structurally similar to `User`, with its own payment methods and a single shareable public link/QR exposing all of them at once. Not in the MVP, but the schema should not have to be rewritten to add it. See [issue #17](https://github.com/ShaneRich5/payup/issues/17).

## Open questions

- Can a guest participant later "claim" themselves and link to a real account? What happens to the receipts recorded against them?
- Are payment methods purely self-reported, or does Payup verify any of them against the provider?
- Should adjustment allocation stay a fixed set of three strategies, or become fully custom per adjustment?
- Should people be reusable across bills via a `contacts` layer, and does a contact carry a phone number for payment requests? — [issue #24](https://github.com/ShaneRich5/payup/issues/24)

Tracked in [`decisions.md`](decisions.md).
