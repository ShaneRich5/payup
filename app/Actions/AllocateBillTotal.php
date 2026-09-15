<?php

namespace App\Actions;

use App\Models\Bill;

/**
 * Turn a bill into the number of cents to ask each recipient for.
 *
 * Item-level money (including item modifiers) already belongs to whoever was
 * assigned the item. Everything the bill adds on top of its items — both
 * stages of bill modifiers, plus tax and tip — is one pool allocated in
 * proportion to each recipient's share of the assigned item total.
 *
 * The allocation is resolved here, once, and frozen into a payment request's
 * amount. It is deliberately not re-derived on read: see docs/split-math.md.
 */
class AllocateBillTotal
{
    /**
     * @param  array<string, int>  $recipientItemCents  recipient id => their share of the item subtotal
     * @return array<string, int> recipient id => cents to request, summing to the assigned
     *                            item total plus the whole bill-level pool
     */
    public function handle(Bill $bill, array $recipientItemCents): array
    {
        if ($recipientItemCents === []) {
            return [];
        }

        $allocated = $this->allocate($bill->billLevelAmountCents(), $recipientItemCents);

        $amounts = [];

        foreach ($recipientItemCents as $id => $itemCents) {
            $amounts[$id] = $itemCents + $allocated[$id];
        }

        return $amounts;
    }

    /**
     * Split a pool of cents across weighted recipients with no cent lost or
     * invented, using the largest-remainder method.
     *
     * Ties are broken by recipient id rather than array order, so the same
     * inputs always produce the same allocation. A pool of zero weight (nobody
     * was assigned an item, but there is still a delivery fee) falls back to an
     * equal split rather than dividing by zero.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    public function allocate(int $poolCents, array $weights): array
    {
        if ($weights === []) {
            return [];
        }

        $totalWeight = array_sum($weights);

        if ($totalWeight === 0) {
            $weights = array_fill_keys(array_keys($weights), 1);
            $totalWeight = count($weights);
        }

        $shares = [];
        $remainders = [];

        foreach ($weights as $id => $weight) {
            $scaled = $poolCents * $weight;
            $floor = $this->floorDiv($scaled, $totalWeight);

            $shares[$id] = $floor;
            $remainders[$id] = $scaled - $floor * $totalWeight;
        }

        $leftover = $poolCents - array_sum($shares);

        $order = array_keys($remainders);
        usort($order, fn (string $a, string $b): int => $remainders[$b] <=> $remainders[$a] ?: strcmp($a, $b));

        foreach (array_slice($order, 0, $leftover) as $id) {
            $shares[$id]++;
        }

        return $shares;
    }

    /**
     * Integer division rounding towards negative infinity, so a discount pool
     * distributes the same way a fee pool does. PHP's intdiv() truncates
     * towards zero, which would leave a negative leftover to hand out.
     */
    private function floorDiv(int $dividend, int $divisor): int
    {
        $quotient = intdiv($dividend, $divisor);

        if ($dividend % $divisor !== 0 && ($dividend < 0) !== ($divisor < 0)) {
            $quotient--;
        }

        return $quotient;
    }
}
