# Payup

Split a restaurant bill with a group: photograph the receipt, split it equally or by item, and see every payment method the person collecting actually accepts.

Payup does **not** move money. It turns a messy paper receipt into an accurate per-person amount, then shows each payer exactly how they can pay the organizer back — Venmo, PayPal.me, Cash App, Zelle, whatever that person has listed. Payments happen in those apps; Payup records that they happened.

## Why

Two separate frictions, neither of which is the arithmetic:

1. **Turning a printed receipt into an itemized split** without re-typing every line by hand.
2. **Not knowing which payment app to use.** The organizer has three apps, you have two, and neither of you knows which ones overlap.

Payup solves both: OCR the receipt, let people claim their items, and surface every payment method the payee accepts in one place.

## How a split works

1. The owner photographs a receipt. OCR extracts the items — best-effort, and always editable.
2. They correct anything OCR got wrong. This is a normal step, not an error path.
3. They add tax and tip, and add recipients — the people splitting the bill. Recipients are reused across every bill: add "Alex" once, and they're there next time too.
4. They assign items to recipients — evenly across a group, or a custom amount per person.
5. Payup generates a payment request per recipient, with a shareable link, showing the amount owed and every payment method the owner accepts.
6. As requests are viewed, reminded, and paid, that activity is tracked against the request.

## Status

Live at [payup.devcorestudios.com](https://payup.devcorestudios.com/). This repository is a from-scratch rebuild of the original app, following current practices for architecture, security, testing, and deployment, and it replaced the original in November 2026. The MVP batch is the first release, `v0.1.0`; see [`docs/releasing.md`](docs/releasing.md) for how releases work.

Progress is tracked on the [Payup Rebuild board](https://github.com/users/ShaneRich5/projects/10), backed by [GitHub Issues](https://github.com/ShaneRich5/payup/issues).

Rough build order — design before schema: minimal layout → stub pages for each screen → data model → auth → bills and reusable recipients → OCR and item correction → payment methods → item splits → shared split view → payment requests.

The stub pages come first deliberately. Workshopping the item-review and shared-split screens tends to surface data-model questions while the schema is still cheap to change. Split-math tests are written alongside the split features, not after them.

## Tech stack

| Layer           | Choice                                                        |
| --------------- | ------------------------------------------------------------- |
| Backend         | Laravel 13 (PHP 8.5)                                          |
| Frontend        | React 19 + Inertia v3, TypeScript                             |
| Styling         | Tailwind CSS v4, Radix UI primitives                          |
| Routing (typed) | Laravel Wayfinder                                             |
| Auth            | Laravel Fortify (incl. 2FA, passkeys)                         |
| Build           | Vite 8                                                        |
| Tests           | Pest 5                                                        |
| Static analysis | Larastan / PHPStan                                            |
| Formatting      | Laravel Pint                                                  |
| OCR             | Claude through the Laravel AI SDK (`laravel/ai`)              |
| API auth        | Laravel Sanctum (tokens for `/api/v1`)                        |
| Hosting         | Render, Neon Postgres, Cloudflare R2, Sentry                  |

## Getting started

Requires PHP 8.5+, Composer, and Node.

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
| [`docs/user-journeys.md`](docs/user-journeys.md) | Who uses Payup, what they need, and the screens each journey touches |
| [`docs/data-model.md`](docs/data-model.md)     | ERD and entity reference                              |
| [`docs/split-math.md`](docs/split-math.md)     | How amounts, shares, and rounding are calculated      |
| [`docs/architecture.md`](docs/architecture.md) | How the web app, API, and future clients fit together |
| [`docs/api.md`](docs/api.md)                   | The `/api/v1` JSON API for the mobile app: auth, endpoints, errors |
| [`docs/decisions.md`](docs/decisions.md)       | Settled decisions and open questions                  |
| [`docs/deployment.md`](docs/deployment.md)     | Production on Render and Neon: setup, config, day-to-day operations |
| [`docs/releasing.md`](docs/releasing.md)       | How changes ship to production, versioning, and tagging |

## Non-negotiables

These constrain the design and are easy to violate by accident:

- **No payment credentials, ever.** A stored payment method is a public handle or link (`venmo.com/u/handle`) — the equivalent of telling someone your Venmo. It is still personal data: never expose one user's payment methods to anyone outside that bill.
- **OCR output is never authoritative.** Every extracted item is freely editable, and correcting them is part of the expected flow.
- **A sent payment request never silently changes.** Its amount is frozen when sent; correcting the underlying bill afterwards creates a new request rather than mutating the old one.
- **Every cent is accounted for.** Item splits must not lose or invent money to rounding. See [`docs/split-math.md`](docs/split-math.md).
- **No running balance between users.** Only bills, their totals, and payment-request status — never a cross-bill "Alex owes you $34" view.
