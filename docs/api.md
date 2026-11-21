# API

A versioned JSON API under `/api/v1` for the Expo mobile app, and later an MCP server. Every endpoint calls the same actions as the web controllers (see [`architecture.md`](architecture.md)), so the app and the web never disagree about the rules.

The API uses bearer tokens only. The web app keeps its session auth and never calls `/api`, so Sanctum's cookie mode is switched off (`config/sanctum.php`).

## Signing in from Expo

1. `POST /api/v1/auth/token` with `email`, `password`, and a `device_name` (e.g. `Device.modelName`).
2. If the account has two-factor authentication, the first attempt returns `422` with `"two_factor": true`. Ask for the 6-digit code and repeat the same request with `code` added. A recovery code goes in `recovery_code` instead, and works only once.
3. Store the returned `token` with `expo-secure-store`, not AsyncStorage.
4. Send `Authorization: Bearer <token>` and `Accept: application/json` on every request.
5. Sign out with `DELETE /api/v1/auth/token`. That revokes only this device's token, then delete it from secure store.

Tokens don't expire on their own. Revoking them is the only way to end one.

```ts
const res = await fetch(`${API_URL}/api/v1/auth/token`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({ email, password, device_name: Device.modelName ?? 'Expo', code }),
});
const body = await res.json();
if (res.status === 422 && body.two_factor) {
    // show the code prompt, then retry with `code`
}
await SecureStore.setItemAsync('payup.token', body.token);
```

## Endpoints

| Method | Path | Auth | Notes |
| --- | --- | --- | --- |
| POST | `/auth/token` | — | Issue a token. Throttled to 5/min per email + IP |
| POST | `/auth/register` | — | `name`, `email`, `password`, `password_confirmation`, `device_name` → token. Throttled to 5/min per IP. Returns 404 if registration is turned off |
| DELETE | `/auth/token` | token | Revoke the current token |
| GET | `/me` | token | The signed-in user |
| GET, POST | `/recipients` | token | The address book. `name` is unique per user |
| GET, PATCH, DELETE | `/recipients/{id}` | token | Deleting detaches the person from every bill |
| GET | `/payment-providers` | token | `{value, label}` pairs for a picker |
| GET, POST | `/payment-methods` | token | `provider`, `handle`, `label?`, `is_default?`. The first method becomes the default |
| GET, PATCH, DELETE | `/payment-methods/{id}` | token | PATCH replaces `provider`/`handle`/`label`. `is_default: true` promotes it |
| GET, POST | `/preview-links` | token | `amount` (dollars, up to 2 decimals), `description?` → a public `url` |
| DELETE | `/preview-links/{id}` | token | Revoke. The public page returns 404 from then on |
| POST | `/receipt-scans` | token | Multipart `receipt` image (10 MB max) → suggested items, tax, tip, plus `receipt_upload_id`. The photo is kept for a day; pass `receipt_upload_id` when creating the bill (phase 2) to keep it with the bill. Throttled to 10/min per user, shared with the web scan |
| POST | `/receipt-scans/{receipt_upload_id}/rescan` | token | Read an uploaded photo again without re-sending it. Same response and throttle |
| GET | `/payment-requests` | token | Your requests across bills, newest first, 25 a page. `filter`: `outstanding` (default), `settled`, `all`; `recipient`: a recipient id. No per-person totals |
| GET | `/payment-requests/{id}` | token | One request with `payments`, `events` (activity log) and, while outstanding, `reminder` (`email_available_at`, ready-made `message`) |
| POST | `/payment-requests/{id}/mark-paid` | token | `amount?` (dollars; omit to settle what's still owed), `payment_method?`. Part payments make it `partially_paid`; overpaying is a 422 on `amount`. Also how a payer's "I've paid" is confirmed |
| POST | `/payment-requests/{id}/dismiss-report` | token | The payer said they paid but it didn't arrive: back to `sent` / `viewed` / `partially_paid` |
| POST | `/payment-requests/{id}/remind` | token | `channel`: `email` (needs an email on the recipient; once a day per request, else 422 on `reminder`) or `manual` (the app shared `reminder.message` itself) |
| POST | `/payment-requests/{id}/cancel` | token | Keeps the row as history; the next send reissues. A 422 on `payment_request` if money is already recorded against it |

Another user's resource returns `404`, never `403`, so the API doesn't reveal that it exists.

## Shapes

- Single resources come wrapped as `{"data": {...}}` and lists as `{"data": [...]}`. Token responses are `{"token": "...", "user": {...}}`.
- Ids are ULID strings.
- Money is in integer cents (`amount_cents`, `unit_price_cents`), next to a `currency` code where one applies. Inputs that mirror the web forms (`amount` on preview links) take dollars.
- Timestamps are ISO-8601 strings.

## Errors

| Status | When | Body |
| --- | --- | --- |
| 401 | Missing or invalid token | `{"message": "Unauthenticated."}` |
| 404 | Not found, or not yours | `{"message": "..."}` |
| 422 | Validation failed | `{"message": "...", "errors": {"field": ["..."]}}` |
| 422 | Two-factor code needed or wrong | same shape plus `"two_factor": true`, with the error on `code` |
| 429 | Throttled | `{"message": "Too Many Attempts."}` plus a `Retry-After` header |

## Phase 2

Bills, items, splits and sending payment requests are still to come ([#73](https://github.com/ShaneRich5/payup/issues/73)); everything that happens to a request after it's sent is above. They wait on the bill-lock branch (`feat/bill-lock-and-flexible-splits`), which changes who may edit a bill, how splits are entered, and how requests are sent and reissued. They'll call the same actions as the web: `CreateBill`, `UpdateBill`, the split actions, `SendPaymentRequests`, and `BillPolicy` for authorization.
