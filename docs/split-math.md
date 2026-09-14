# Split math

This is the part of Payup most likely to carry subtle bugs. It is also the part users will notice immediately when it is wrong, because the numbers will not add up to the receipt they are holding.

**The invariant:** the sum of all participants' totals equals the bill total, exactly, in every scenario. No lost cents, no invented cents.

## Store integers, always

All money is stored and calculated in integer cents (`*_cents` columns). Never floats — `0.1 + 0.2 != 0.3` and a bill is not the place to discover that. Convert to a display string only at the presentation edge.

For currencies without minor units, see the multi-currency issue ([#20](https://github.com/ShaneRich5/payup/issues/20)); the MVP assumes two decimal places.

## Order of operations

1. Compute each participant's **item subtotal** from their line-item assignments.
2. Allocate each **adjustment** across participants according to its strategy.
3. Sum to each participant's **total owed**.
4. Distribute any rounding remainder (see below).
5. Assert the totals sum to the bill total. Fail loudly if not.

## Item subtotals

**Equal mode.** Every participant's item subtotal is the bill subtotal divided evenly.

**Itemized mode.** For each line item, the item's total (`quantity * unit_price_cents`) is divided among its assignments in proportion to `shares`. A participant's item subtotal is the sum of their portions.

**Mixed mode.** Items with assignments are split as itemized. Items with no assignments are divided evenly across _all_ participants on the bill. This is the case to watch: an unassigned item is not free, and it is not the organizer's problem alone — it is everyone's.

## Adjustment allocation

Each adjustment has one of three strategies:

| Strategy       | Allocation                                                        |
| -------------- | ----------------------------------------------------------------- |
| `proportional` | In proportion to each participant's item subtotal                 |
| `equal`        | Divided evenly across all participants                            |
| `assigned`     | Divided evenly across the specifically targeted participants only |

Discounts are negative amounts, so the same code path handles them without branching on sign. A discount allocated proportionally reduces the bigger eaters' shares more, which is what people expect.

Tax and tip are almost always `proportional`. The person who ordered the $8 salad should not pay the same tip as the person who ordered the $60 steak.

## Rounding

Dividing money rarely comes out even. $10.00 across 3 people is $3.333... each, and three $3.33 payments leave a cent on the table.

**Use the largest-remainder method:**

1. Give everyone the floor of their exact share.
2. Compute the remainder: total minus the sum of the floors.
3. Distribute the remaining cents one each to the participants with the largest fractional parts.
4. Break ties deterministically — by participant ID, not by hash-map order — so the same bill always produces the same result.

For $10.00 across 3 people this yields $3.34, $3.33, $3.33. Someone pays the extra cent, it sums to exactly $10.00, and it is the same someone every time the bill is recomputed.

Apply this **per allocation step**, not once at the end. Each adjustment is distributed with its own remainder pass, otherwise the error compounds across steps.

## Cases that must be tested

Called out because they are the ones that break:

- $10.00 split equally across 3 people — classic remainder.
- One item shared by a subset while others have their own items — mixed mode.
- One item split unevenly via `shares` (2 of 3 shares to one person).
- A proportional adjustment where one participant has a $0 item subtotal. They should owe $0 of a proportional tax — and this must not divide by zero.
- A discount large enough to bring a participant's total to $0. Nobody should owe a negative amount; decide explicitly whether the excess redistributes or is dropped.
- A bill with one participant. Everything should land on them with no remainder logic firing.
- A bill where every item is unassigned. Should behave identically to equal mode.
- Recomputation stability: computing the same bill twice produces byte-identical splits.

Each one belongs in the test suite before the feature ships. See [issue #16](https://github.com/ShaneRich5/payup/issues/16).

## Splits are derived, not stored state

A `Split` row is a cached computation, not a source of truth. It is recomputed whenever the bill's items, assignments, adjustments, or participants change, and frozen when the bill is finalized.

Receipts, by contrast, are real records of things that happened in the world. Never recompute or mutate one.
