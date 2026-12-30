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
| POST | `/auth/register` | — | `name`, `email`, `password`, `password_confirmation`, `device_name`, `invite_code?` → token. While sign-up is invite-only, a missing or wrong `invite_code` is a 422 on that field, before anything else is checked. Throttled to 5/min per IP. Returns 404 if registration is turned off |
| DELETE | `/auth/token` | token | Revoke the current token |
| GET | `/me` | token | The signed-in user |
| GET, POST | `/recipients` | token | The address book. `name` is unique per user |
| GET, PATCH, DELETE | `/recipients/{id}` | token | Deleting detaches the person from every bill |
| GET | `/payment-providers` | token | `{value, label}` pairs for a picker |
| GET, POST | `/payment-methods` | token | `provider`, `handle`, `label?`, `is_default?`. The first method becomes the default |
| GET, PATCH, DELETE | `/payment-methods/{id}` | token | PATCH replaces `provider`/`handle`/`label`. `is_default: true` promotes it |
| GET, POST | `/preview-links` | token | `amount` (dollars, up to 2 decimals), `description?` → a public `url` |
| DELETE | `/preview-links/{id}` | token | Revoke. The public page returns 404 from then on |
| POST | `/receipt-scans` | token | Multipart `receipt` image (10 MB max) → suggested items, tax, tip, `merchant_name` and `occurred_on` (`YYYY-MM-DD`; both `null` when unread), plus `receipt_upload_id`. The photo is kept for a day; pass `receipt_upload_id` when creating the bill to keep it with the bill. Throttled to 10/min per user, shared with the web scan |
| POST | `/receipt-scans/{receipt_upload_id}/rescan` | token | Read an uploaded photo again without re-sending it. Same response and throttle |
| GET, POST | `/bills` | token | The list is a summary (counts, totals, `locked`). POST takes the web form's body (below) → the full bill |
| GET, PATCH | `/bills/{id}` | token | The full bill: items with their splits, modifiers, people with `allocated_cents` and `share_cents`, `unassigned_cents`, `can_send_requests`. PATCH takes the same body as create. Send an existing item's `id` to keep that item and its splits; items without an `id` are created, and saved items left out are deleted (below) |
| POST | `/bills/{id}/recipients` | token | `name`, `email?`, `phone?`. Reuses an address-book entry with that name → the bill |
| POST | `/bills/{id}/recipients/me` | token | "Add me": the owner takes a share. It counts in the split but never gets a request → the bill |
| DELETE | `/bills/{id}/recipients/{recipientId}` | token | Takes them, and their splits, off the bill. They stay in the address book → the bill |
| PUT | `/bills/{id}/items/{itemId}/split` | token | Replace who an item is assigned to and how it's divided (below) → the bill |
| DELETE | `/bills/{id}/items/{itemId}/split` | token | Unassign the item, putting its cost back on the owner → the bill |
| GET | `/bills/{id}/payment-requests` | token | Every request on the bill, cancelled ones included, each with its share `url` and `breakdown` |
| POST | `/bills/{id}/payment-requests` | token | Send requests to everyone with items and no live request. `201` with the new ones, or `200` and `[]` when there's nobody left to ask. Allowed on a locked bill |
| GET | `/payment-requests` | token | Your requests across bills, newest first, 25 a page. `filter`: `outstanding` (default), `settled`, `all`; `recipient`: a recipient id. No per-person totals |
| GET | `/payment-requests/{id}` | token | One request with `payments`, `events` (activity log) and, while outstanding, `reminder` (`email_available_at`, ready-made `message`) |
| POST | `/payment-requests/{id}/mark-paid` | token | `amount?` (dollars; omit to settle what's still owed), `payment_method?`. Part payments make it `partially_paid`; overpaying is a 422 on `amount`. Also how a payer's "I've paid" is confirmed |
| POST | `/payment-requests/{id}/dismiss-report` | token | The payer said they paid but it didn't arrive: back to `sent` / `viewed` / `partially_paid` |
| POST | `/payment-requests/{id}/remind` | token | `channel`: `email` (needs an email on the recipient; once a day per request, else 422 on `reminder`) or `manual` (the app shared `reminder.message` itself) |
| POST | `/payment-requests/{id}/cancel` | token | Keeps the row as history; the next send reissues. A 422 on `payment_request` if money is already recorded against it |

Another user's resource returns `404`, never `403`, so the API doesn't reveal that it exists.

Every endpoint that changes a bill returns the whole updated bill, so the app can redraw shares and the unassigned remainder from one reply.

### Creating a bill

Money goes in as dollar strings, the same as the web form, and comes back as integer cents:

- `tax` and `tip` default to `0`.
- Item modifiers are signed, so `"-3.00"` is a discount.
- Bill modifiers state their direction in `operation`. A `percentage` is measured against its stage's base; see [`split-math.md`](split-math.md).

```json
POST /api/v1/bills
{
    "title": "Dinner at Nopa",
    "occurred_on": "2026-11-01",
    "tax": "2.00",
    "tip": "3.00",
    "items": [
        {"description": "Carbonara", "quantity": 1, "unit_price": "12.00",
         "modifiers": [{"description": "Extra guanciale", "amount": "1.50"}]},
        {"description": "Tiramisu", "quantity": 2, "unit_price": "4.50"}
    ],
    "modifiers": [
        {"name": "Service", "calculation_type": "percentage", "operation": "add",
         "stage_applied_to": "post_total", "value": "10"}
    ]
}
```

This returns `201` with `subtotal_cents: 2250` and `total_cents: 2975`: a 225-cent service charge (10%), 200 tax and 300 tip.

To edit a bill, `PATCH /api/v1/bills/{id}` with the whole body again, giving each item you're keeping its `id` from the bill:

- **Kept items keep their splits.** If an item's total changes, even and by-shares splits are re-resolved with the same weights. Exact amounts stay while they still fit the new total and are cleared once they don't.
- **An item without an `id` is new**, and so is one whose `id` isn't on this bill.
- **A saved item that's left out is deleted**, along with its splits.
- **Modifiers are replaced** on every save, on items and on the bill.

### Splitting an item

`mode` picks how the item's `total_cents` is divided. The server resolves the split to cents once, using the largest-remainder method, so an item's splits always add up exactly. Each of these is a separate request body:

```json
PUT /api/v1/bills/{id}/items/{itemId}/split

{"recipient_ids": ["<alex id>", "<sam id>"]}

{"mode": "shares", "splits": [
    {"recipient_id": "<alex id>", "shares": 2},
    {"recipient_id": "<sam id>", "shares": 1}
]}

{"mode": "amounts", "splits": [
    {"recipient_id": "<alex id>", "amount": "4.00"},
    {"recipient_id": "<sam id>", "amount": "5.00"}
]}
```

- `even` is the default. An empty `recipient_ids` unassigns the item.
- `amounts` may add up to less than the item, and the rest stays with the owner (`unassigned_cents`). More than the item is a 422 on `splits`.
- Only people already on the bill can be assigned.
- Tax, tip and fees are never split by hand. They're spread across each person's items in proportion when requests are sent, which is what `share_cents` previews.

## Shapes

- Single resources come wrapped as `{"data": {...}}` and lists as `{"data": [...]}`. Token responses are `{"token": "...", "user": {...}}`.
- Ids are ULID strings.
- Money is in integer cents (`amount_cents`, `unit_price_cents`), next to a `currency` code where one applies. Inputs that mirror the web forms (`amount` on preview links) take dollars.
- Timestamps are ISO-8601 strings.

## Errors

| Status | When | Body |
| --- | --- | --- |
| 401 | Missing or invalid token | `{"message": "Unauthenticated."}` |
| 403 | The bill is locked: it has live payment requests, so nothing that decides what anyone owes can change until they're cancelled | `{"message": "...", "code": "bill_locked"}` |
| 404 | Not found, or not yours | `{"message": "..."}` |
| 422 | Validation failed | `{"message": "...", "errors": {"field": ["..."]}}` |
| 422 | Two-factor code needed or wrong | same shape plus `"two_factor": true`, with the error on `code` |
| 429 | Throttled | `{"message": "Too Many Attempts."}` plus a `Retry-After` header |

## Still to come

Bills can't be deleted on the web yet, so there's no `DELETE /bills/{id}`.
