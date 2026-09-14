# Decisions and open questions

A running record of what is settled and what is not, so the same debates do not get re-litigated from memory.

## Settled

**Payup does not move money.**
It records amounts owed and proof of payment. Actual transfers happen in Venmo, Cash App, and friends. This keeps Payup out of payment processing, regulatory scope, and holding funds.

**Payment methods are stored handles, not integrations.**
A payment method is a user-entered provider plus a public handle or deep link. No OAuth, no provider APIs, no verification in v1. This collapses what would have been the largest integration surface in the project into a CRUD form.

**Receipt-centric, not a ledger.**
No running balances between users. A bill computes per-person shares; receipts record payment. There is no "Alex owes you $34 overall" view, and adding one would change the data model substantially.

**OCR is best-effort and required for the MVP.**
Accuracy is explicitly _not_ expected to be high. Manual correction is a normal step in the flow, not a fallback for rare failures. The UX must make correcting items fast.

**No per-item OCR confidence scoring in the MVP.**
All extracted items are presented identically and are equally editable. Possible later enhancement.

**Receipts are immutable.**
Once recorded, a payment receipt is never edited. Corrections create new records.

**Bill-domain records use ULID primary keys; `users` stays auto-incrementing.**
Bill, line item, and participant ids appear in URLs and will appear in shared split links, so a sequential integer would let anyone enumerate other people's bills and read the total count off the newest id. ULIDs are used rather than UUIDv4 because they sort lexicographically by creation time, so `order by id` stays meaningful and index locality stays reasonable. `users` is untouched: it is never addressed by id in a URL, and Fortify, passkeys, sessions, and two-factor all key off it, so changing it would be risk without benefit.

Routes constrain these parameters with `whereUlid()`, so a guessed integer never reaches a query.

**Money is stored as integer cents; a bill's subtotal is derived, not stored.**
Every amount is an integer `*_cents` column, never a float. A bill's subtotal is summed from its line items on read rather than persisted, so the two cannot disagree after an edit. See [`split-math.md`](split-math.md).

**Dollars are converted to cents at the HTTP boundary.**
Validation caps prices at two decimal places, and the form request narrows the payload into a typed shape before the action sees it. The action never receives loose request data, which is what lets the same action serve a future mobile or MCP client.

**Editing a bill replaces its line items wholesale.**
An update deletes the existing items and inserts the submitted set, rather than matching them up by id. Nothing references a line item yet, so no identity is worth preserving, and accepting ids from the client would mean guarding against ids that belong to someone else's bill. Revisit when item assignments land ([issue #9](https://github.com/ShaneRich5/payup/issues/9)) — at that point item identity starts carrying meaning and a sync strategy is needed.

**Bill visibility is enforced by scoping the query, not by a policy — for now.**
A bill is resolved through the current user's own bills, so another person's bill is a 404 rather than a 403: you should not be able to learn that a bill exists. This belongs in a `BillPolicy` once bills become visible to their participants and "may view" stops meaning "organized it". That will want an `app/Policies` directory, which does not exist yet.

**Guests are first-class.**
A participant does not need an account. A bill has to work when the organizer is the only user with a login.

**Rebuild rather than refactor.**
The live app at `payup.devcorestudios.com` is being rebuilt from scratch in this repository to follow current practices for architecture, security, testing, and deployment.

**Stack: Laravel 13 + Inertia v3 + React 19.**
Server-driven SPA, no separate API needed for the web client. See [`architecture.md`](architecture.md).

**Web and API stay separate surfaces.**
Inertia serves the web SPA; a future versioned JSON API serves mobile and MCP clients. Both call the same actions. Business logic goes in actions from day one so this stays cheap.

## Open

**Which OCR provider?**
Needs evaluating on accuracy against real receipts, cost per scan, and integration effort. Sits behind an adapter interface so the choice is reversible. — [issue #6](https://github.com/ShaneRich5/payup/issues/6)

**Can a guest claim their participant record later?**
If a guest signs up, do their past participants and receipts link to the new account? Affects whether `participant.user_id` can be backfilled and what that means for immutable receipts already recorded against the guest.

**Should people be reusable across bills?**
Today a `Participant` is created fresh per bill, so the same friends are retyped every time. The reusable layer would be a `contacts` table (owner, name, phone) that `Participant` points at through a nullable `contact_id` — **not** a pivot between participant and bill. `Participant` has to stay the per-bill row because item assignments, splits, and receipts all attach to a person on a specific bill; a pivot would only rename that row and move those foreign keys onto it. The change is purely additive, so nothing needs deciding now to keep it open. The motivating case — texting someone their share — is mostly a notifications problem (SMS provider, consent, opt-out), not a schema one. — [issue #24](https://github.com/ShaneRich5/payup/issues/24)

**Are adjustment allocation strategies a fixed set or custom per adjustment?**
Currently three: `proportional`, `equal`, `assigned`. Fully custom rules would be more flexible and significantly harder to test. — [issue #10](https://github.com/ShaneRich5/payup/issues/10)

**Is there production data to migrate?**
Unknown whether the live app has real users. Determines whether this is a clean slate or a migration, and whether a data export / account deletion path is needed for privacy hygiene.

**Keep the `devcorestudios.com` subdomain?**
Or move the relaunch to a fresh deployment target.

**How far to design for the Merchant use case up front?**
The long-term business angle (one shareable link/QR replacing a wall of provider QR codes) is structurally similar to consumer splits. The question is how much to build toward it now versus keeping v1 strictly consumer-focused without painting into a corner. — [issue #17](https://github.com/ShaneRich5/payup/issues/17)

**What does a discount that exceeds someone's share do?**
If allocation would push a participant below zero, does the excess redistribute across others, or is it dropped? Needs an explicit answer before discounts ship. — [`split-math.md`](split-math.md)
