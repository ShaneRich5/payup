# Payup

Split a restaurant bill with a group: photograph the receipt, split it equally or by item, and see every payment method the person collecting actually accepts.

Payup does **not** move money. It turns a messy paper receipt into an accurate per-person amount, then shows each payer exactly how they can pay the organizer back — Venmo, PayPal.me, Cash App, Zelle, whatever that person has listed. Payments happen in those apps; Payup records that they happened.

## Why

Two separate frictions, neither of which is the arithmetic:

1. **Turning a printed receipt into an itemized split** without re-typing every line by hand.
2. **Not knowing which payment app to use.** The organizer has three apps, you have two, and neither of you knows which ones overlap.

Payup solves both: OCR the receipt, let people claim their items, and surface every payment method the payee accepts in one place.

## How a split works

1. The organizer photographs a receipt. OCR extracts the line items — best-effort, and always editable.
2. They correct anything OCR got wrong. This is a normal step, not an error path.
3. They add participants. Participants can be registered users or guests (name only, no account needed).
4. They choose how to split: equally, itemized (assign items to people, including items shared across a subset), or a mix of both on the same bill.
5. Adjustments — tax, tip, discount, service charge — are allocated proportionally across the bill or assigned to specific people.
6. The split is shared. Each payer sees what they owe and every payment method the payee accepts.
7. As people pay, payments are recorded as receipts. A recorded receipt is immutable; a correction is a new record.

## Status

Being rebuilt from scratch. The current live version runs at [payup.devcorestudios.com](https://payup.devcorestudios.com/); this repository is the rebuild, following current practices for architecture, security, testing, and deployment.

Progress is tracked on the [Payup Rebuild board](https://github.com/users/ShaneRich5/projects/10), backed by [GitHub Issues](https://github.com/ShaneRich5/payup/issues).

Rough build order — design before schema: minimal layout → stub pages for each screen → data model → auth → payment methods → bills → OCR and line-item correction → split modes → shared split view → payment receipts.

The stub pages come first deliberately. Workshopping the line-item review and shared-split screens tends to surface data-model questions while the schema is still cheap to change. Split-math tests are written alongside the split features, not after them.

## Tech stack

| Layer           | Choice                                                        |
| --------------- | ------------------------------------------------------------- |
| Backend         | Laravel 13 (PHP 8.4)                                          |
| Frontend        | React 19 + Inertia v3, TypeScript                             |
| Styling         | Tailwind CSS v4, Radix UI primitives                          |
| Routing (typed) | Laravel Wayfinder                                             |
| Auth            | Laravel Fortify (incl. 2FA, passkeys)                         |
| Build           | Vite 8                                                        |
| Tests           | Pest 5                                                        |
| Static analysis | Larastan / PHPStan                                            |
| Formatting      | Laravel Pint                                                  |
| OCR             | Not yet chosen — see [`docs/decisions.md`](docs/decisions.md) |

## Getting started

Requires PHP 8.4+, Composer, and Node.

```bash
git clone git@github.com:ShaneRich5/payup.git
cd payup
composer setup
```

`composer setup` installs dependencies, creates `.env`, generates an app key, runs migrations, and builds assets.

Then start everything (server, queue worker, Vite) with one command:

```bash
composer dev
```

The app is served at http://localhost:8000.

## Common commands

| Command                      | What it does                                   |
| ---------------------------- | ---------------------------------------------- |
| `composer dev`               | Run server, queue worker, and Vite together    |
| `composer test`              | Clear config, lint, type-check, then run tests |
| `composer ci:check`          | Full CI gate: frontend checks, TS types, tests |
| `composer lint`              | Fix PHP formatting with Pint                   |
| `composer types:check`       | PHPStan static analysis                        |
| `php artisan test --compact` | Run the test suite only                        |
| `npm run dev`                | Vite dev server only                           |
| `npm run build`              | Production asset build                         |
| `npm run types:check`        | TypeScript type-check                          |

To run a narrower set of tests, pass a path or filter:

```bash
php artisan test --compact --filter=splitsEqually
```

## Documentation

| Document                                       | Contents                                              |
| ---------------------------------------------- | ----------------------------------------------------- |
| [`docs/data-model.md`](docs/data-model.md)     | ERD and entity reference                              |
| [`docs/split-math.md`](docs/split-math.md)     | How amounts, shares, and rounding are calculated      |
| [`docs/architecture.md`](docs/architecture.md) | How the web app, API, and future clients fit together |
| [`docs/decisions.md`](docs/decisions.md)       | Settled decisions and open questions                  |

## Non-negotiables

These constrain the design and are easy to violate by accident:

- **No payment credentials, ever.** A stored payment method is a public handle or link (`venmo.com/u/handle`) — the equivalent of telling someone your Venmo. It is still personal data: never expose one user's payment methods to anyone outside that bill.
- **OCR output is never authoritative.** Every extracted line item is freely editable, and correcting them is part of the expected flow.
- **Receipts are immutable.** Once a payment is recorded, it is never edited. Corrections are new records.
- **Every cent is accounted for.** Splits must not lose or invent money to rounding. See [`docs/split-math.md`](docs/split-math.md).
- **Payup is receipt-centric, not a ledger.** There are no running balances between users — only bills, computed shares, and proof of payment.
