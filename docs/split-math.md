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

This only applies to an **equal** split of one item. A custom split (the organizer typing in "$4.00 for Alex, $6.00 for Sam") is just the numbers the organizer entered; there's nothing to compute.

## Bill-level totals

`Bill.subtotal_cents` and `Bill.total_cents` are stored columns, recalculated by `Bill::recalculateTotals()`:

```
subtotal_cents = sum(bill_items.total_cents)
total_cents    = subtotal_cents + tax_cents + tip_cents
```

`BillItem.total_cents` is `unit_price_cents * quantity`, also stored, computed once when the item is saved.

## Cases that must be tested

- A $10.00 item split evenly across 3 recipients — the classic remainder case.
- A single-item bill, single recipient — no remainder logic should fire.
- Recalculating totals after adding, editing, and removing items — the stored total must track every change, never drift.
- Zero-quantity or zero-price items don't break `total_cents`.
- Tax and tip default to zero when left blank and don't corrupt `total_cents`.

Not yet applicable, pending [`BillItemSplit`](data-model.md) ([issue #9](https://github.com/ShaneRich5/payup/issues/9)):

- Sum of one item's splits equals that item's `total_cents` for an equal split.
- An uneven number of people against an item whose price isn't evenly divisible.
- Whether an intentional over- or under-allocation is rejected or allowed (see the open question in [`decisions.md`](decisions.md)).

## Splits are stored, not derived

A `BillItemSplit` row, once created, is the actual number that was agreed to. It is not recomputed from the bill on every read. If the bill changes in a way that should affect existing splits, that's an explicit re-split, not an automatic recalculation happening silently underneath a rendered page.

`Bill`'s own totals are the one thing in this schema that _is_ recalculated live — see [`decisions.md`](decisions.md) for why bill totals and item splits made opposite choices.
