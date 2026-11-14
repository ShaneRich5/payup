# Split math

**The invariant:** the sum of a bill item's splits should equal that item's total, exactly. No lost cents, no invented cents.

This document is lighter than an earlier version of itself. The original design derived every split on every read from stored `shares` and a bill-level `Adjustment` allocation strategy, which meant rounding had to be correct forever, on every render. The current design ([`data-model.md`](data-model.md)) resolves a split once, when it's made, and stores the actual `amount_cents` — so most of what used to be "split math" is now just "how to compute the number once, correctly, before saving it." See [`decisions.md`](decisions.md) for why that changed.

## Store integers, always

All money is stored and calculated in integer cents (`*_cents` columns). Never floats — `0.1 + 0.2 != 0.3` and a bill is not the place to discover that. Convert to a display string only at the presentation edge.

For currencies without minor units, see the multi-currency issue ([#20](https://github.com/ShaneRich5/payup/issues/20)); the MVP assumes two decimal places.

## Where rounding still matters

Splitting one item's total evenly across N recipients rarely comes out even. $10.00 across 3 people is $3.333... each, and three $3.33 splits leave a cent on the table.

**Use the largest-remainder method, once, at the moment the split is created:**

1. Give everyone the floor of their exact share.
2. Compute the remainder: the item's total minus the sum of the floors.
3. Distribute the remaining cents one each to the recipients with the largest fractional parts.
4. Break ties deterministically — by recipient id, not by array order — so re-running the same split produces the same result.

For a $10.00 item split evenly three ways: $3.34, $3.33, $3.33. Someone gets the extra cent, it sums to exactly $10.00, and — because the result is stored, not recomputed — it stays that way even if this algorithm is later changed.

The same method handles a **split by shares**: weights instead of equal parts. A $10.00 item split 2:1 is $6.67 and $3.33 — the 2-share person's exact share is $6.666…, the largest fractional part, so they get the leftover cent.

An **exact-amount** split (the organizer typing in "$4.00 for Alex, $5.50 for Sam" on a $10.00 item) is just the numbers entered; there's nothing to compute. Those numbers may add up to less than the item — the 50¢ left over is the owner's, exactly like an unassigned item — but never more, which would invent money nobody spent.

## Bill-level totals

`Bill.subtotal_cents` and `Bill.total_cents` are stored columns, recalculated by `Bill::recalculateTotals()`:

```
subtotal_cents = sum(bill_items.total_cents)
pre_total      = subtotal_cents + sum(pre-total modifiers, measured against subtotal_cents)
total_cents    = pre_total + tax_cents + tip_cents
                 + sum(post-total modifiers, measured against pre_total)
```

`BillItem.total_cents` is `unit_price_cents * quantity` plus its own modifiers, also stored, computed once when the item is saved.

### Modifiers resolve against a stage base, not a running total

Each `BillModifier` is measured against one fixed number:

- a `pre_total` modifier against the item subtotal,
- a `post_total` modifier against the pre-total.

Never against the total so far. Two consequences, both deliberate:

- **Percentages don't compound.** A 20% gratuity and a 10% service charge on a $100 pre-total are $20 and $10, not $20 and $12.
- **Order doesn't matter.** Reordering two modifiers in the same stage cannot change any total, so `sort_order` is display order only and a rounding difference can never depend on it.

Tax and tip are flat amounts applied at the post-total stage. Because post-total percentages measure against the pre-total, a gratuity is computed on the pre-tax figure — the ordinary restaurant rule.

Each modifier is rounded **once**, to the nearest cent, when it is resolved, and that result is stored in `BillModifier.amount_cents`. Summing rounded per-modifier amounts is what makes the stored total reproduce exactly what a receipt lists line by line; rounding only the stage sum would show lines that don't add up to the total printed under them.

A worked example — $100.00 of items, a 10% promo, 8.10 tax, a 20% large-party gratuity, and an $8.00 delivery fee:

```
Items subtotal:       $100.00
Promo discount (10%):  -$10.00   10% of 100.00
------------------------------
Pre-total:             $90.00
Sales tax:              +$8.10
Large-party gratuity:  +$18.00   20% of 90.00, not of 100.00
Delivery fee:           +$8.00
------------------------------
Total:                $124.10
```

## Allocating a bill across recipients

Bill-level money has to become per-person money before a payment request can be sent. `AllocateBillTotal` does that, once per send, across **everyone on the bill with items** — including the owner, if they put themselves on it:

1. Start from each recipient's assigned item total. Item modifiers are already folded into `BillItem.total_cents`, so extra cheese follows the person who ordered the burger without any allocation step.
2. Take everything the bill adds on top of its items as one pool: both modifier stages, plus tax and tip (`Bill::billLevelAmountCents()`, i.e. `total_cents - subtotal_cents`).
3. Allocate that pool in proportion to each recipient's share of the assigned item total, using the same largest-remainder method described above — floors first, then the leftover cents to the largest fractional parts, ties broken by recipient id.
4. Each recipient owes their item total plus their slice of the pool. The amounts sum to exactly the bill total.

Proportional is the default for everything bill-level; assigning a fee, tax or tip to one person instead is backlog ([#28](https://github.com/ShaneRich5/payup/issues/28)).

**Every send allocates the whole bill**, then creates requests only for people without a live one. Allocating just the people in the current batch would give each batch the entire pool again and charge tax, tip and fees twice ([#48](https://github.com/ShaneRich5/payup/issues/48)). This is only safe because a bill with live requests is locked: the allocation can't move between batches, so a reissued request asks for exactly what the cancelled one did, and the live requests plus the owner's share always add up.

**The owner's own share** is allocated like anyone else's — that's what makes a bill with the owner's dishes on it balance — but no request is created for it. The bill page shows it as "Your share".

The pool is allocated as a whole rather than per modifier: allocating each modifier separately would round five times instead of once and hand out five separate leftover cents, for no gain in explainability.

A negative pool (a promo bigger than the fees) allocates identically — the floor is taken toward negative infinity so the leftover is always a positive number of cents to hand out, whichever way the pool points.

Two edge cases worth knowing:

- **Nobody was assigned an item, but the bill has a fee.** Proportional allocation would divide by zero, so the pool is split equally instead.
- **Only part of the bill's items are assigned.** The whole pool is still allocated across whoever is on the list, so the returned amounts total the assigned items plus the entire pool — not the bill total. The difference is the unassigned items, and the owner covers them. This is deliberate rather than an error: it lets an organizer knowingly pick up a dish. Both the bill page and the assignment page show the unassigned remainder so it is never silent.

## Cases that must be tested

- A $10.00 item split evenly across 3 recipients — the classic remainder case.
- A single-item bill, single recipient — no remainder logic should fire.
- Recalculating totals after adding, editing, and removing items — the stored total must track every change, never drift.
- Zero-quantity or zero-price items don't break `total_cents`.
- Tax and tip default to zero when left blank and don't corrupt `total_cents`.
- A post-total percentage measured against the pre-total, not the subtotal.
- Two post-total percentages that must not compound with each other.
- A percentage that lands on a fraction of a cent (8.25% of $3.33) rounds once, to the nearest cent.
- A bill-level pool allocated across recipients sums to exactly the bill total, for a fee and for a discount.
- The same allocation run twice, with the recipients in a different order, gives the same person the extra cent.
- Sum of one item's splits equals that item's `total_cents` for an equal split, including an item whose price isn't evenly divisible by the number of people on it.
- Recipients are asked for their own assigned items plus a share of the pool proportional to those items — not an equal cut.
- An item assigned to nobody is billed to nobody.
- An item split by shares sums to its total, with the leftover cent going to the largest fractional share.
- Exact amounts that add up to less than the item leave the shortfall unassigned; amounts that add up to more are refused.
- Cancelling one request and sending again reissues it for the same amount, and the live requests still total the assigned items plus the pool once — never the pool twice.
- The owner's own share is part of the allocation but never becomes a request.

## Splits are stored, not derived

A `BillItemSplit` row, once created, is the actual number that was agreed to. It is not recomputed from the bill on every read. If the bill changes in a way that should affect existing splits, that's an explicit re-split, not an automatic recalculation happening silently underneath a rendered page.

`Bill`'s own totals are the one thing in this schema that _is_ recalculated live — see [`decisions.md`](decisions.md) for why bill totals and item splits made opposite choices.
