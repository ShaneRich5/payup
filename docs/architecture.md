# Architecture

## Shape of the app

Payup is a Laravel monolith serving a React SPA through Inertia. There is no separate frontend build to deploy, no client-side router to keep in sync with server routes, and no hand-written API layer for the web app to consume.

```
Browser (React 19 + TS)
    |  Inertia page visits — props in, no REST layer
Laravel 13 (PHP 8.5)
    |
    +-- Actions / services  <-- all business logic lives here
    +-- Eloquent models
    +-- OCR adapter  -----> Laravel AI SDK -> Claude (vision, structured output)
```

## Business logic goes in actions, not controllers

This matters more here than in a typical app, because Payup will eventually have **three** clients: the web SPA, a mobile app, and possibly an MCP server.

Controllers translate a request into a call and a response. They do not compute anything. Split calculation, adjustment allocation, OCR ingestion, and receipt recording all live in invokable action classes under `app/Actions/`, so every client calls the same code.

If split math ever exists in a controller, it will eventually exist in _two_ controllers, and they will disagree.

## Web and API are separate surfaces

Inertia is a rendering protocol, not an API. It returns props shaped for a specific React page, and coupling a mobile client to that shape would mean every UI change breaks the app store build.

So:

- **`routes/web.php`** — Inertia routes for the web SPA. Session auth. Returns page components with props.
- **`routes/api.php`** — versioned JSON endpoints for mobile and MCP clients. Token auth. Returns Eloquent API Resources.

Both call the same actions. The cost of this arrangement is maintaining two response shapes for overlapping features; the benefit is that neither client constrains the other. Pushing logic into actions early is what keeps that cost low.

The API's first phase covers auth, the address book, payment methods, preview links and receipt scans. Bills, splits and payment requests come next. See [`api.md`](api.md).

## Typed routes via Wayfinder

Laravel Wayfinder generates TypeScript functions from Laravel routes. Import from `@/actions/` for controller actions and `@/routes/` for named routes rather than hardcoding URL strings in React.

Routes stay defined in PHP, and a renamed route becomes a TypeScript compile error instead of a 404 someone finds in production.

## OCR sits behind an adapter

The first OCR provider will probably not be the last — accuracy, cost, and latency will all look different once run against real receipts.

So OCR lives behind a single interface (`App\Ocr\ReceiptOcrProvider`) with one job: take a photo stored on the receipts disk, return candidate line items plus whatever tax and tip were printed on the receipt. The provider is swappable without touching the bill-creation flow, and it can be faked in tests so the suite never makes a network call or pays per request.

Today's implementation, `AiReceiptOcrProvider`, prompts a Laravel AI SDK agent (`App\Ai\Agents\ReceiptReader`) with the photo attached. The agent declares a structured-output schema, so the reply arrives as data rather than JSON text to parse, and asks Anthropic for low effort, because this is a fixed-shape extraction. The model is `ANTHROPIC_OCR_MODEL`. `OCR_DRIVER` chooses between it (`anthropic`) and `FakeReceiptOcrProvider` (`fake`, the default). The default is `fake` everywhere, so a local or CI run never spends money unless the driver is set on purpose. Tests of the real provider use `ReceiptReader::fake()`.

OCR output is always treated as a _suggestion_. It flows into the editable line-item UI, never straight into a finalized bill.

## Authorization boundaries

Two rules the whole app depends on:

1. **Payment methods are visible only to recipients on a bill.** A payment method is a public handle, but publishing the full set of someone's handles to strangers is still a leak.
2. **A bill with sent payment requests is closed.** Items and splits stop being editable once requests have gone out, because people have started paying against amounts that were already frozen.

Both belong in policies, not in controller conditionals.

## Testing strategy

- **Unit tests** for split math — pure functions over integer cents, no database needed for most of it. This is where the bulk of the edge-case coverage lives.
- **Feature tests** for HTTP flows: creating a bill, assigning items, sharing a split, recording a receipt, and the authorization boundaries above.
- **Faked OCR** in every test. The real provider is never called from the suite.

`composer ci:check` runs the full gate: frontend checks, TypeScript types, Pint, PHPStan, and Pest.

## Deployment

Currently deployed via Dokku on a DigitalOcean droplet at `payup.devcorestudios.com`, alongside another app. A staging environment mirroring production is planned ([issue #15](https://github.com/ShaneRich5/payup/issues/15)), as is moving deploys into CI ([issue #3](https://github.com/ShaneRich5/payup/issues/3)) instead of running them by hand.

Secrets live in per-environment stores. None are committed to the repository.

The plan for deploying this rebuild (Dokku on the shared droplet, Supabase Postgres, nightly backups to R2) is in [`deployment.md`](deployment.md).
