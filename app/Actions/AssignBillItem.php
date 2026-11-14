<?php

namespace App\Actions;

use App\BillItemSplitMode;
use App\Models\BillItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Replace who one item is assigned to, and how its total is divided between
 * them. The result is resolved to cents once, here, and stored — see
 * docs/split-math.md.
 *
 * An empty assignment is valid: it unassigns the item, putting its cost back
 * on the owner.
 */
class AssignBillItem
{
    public function __construct(private AllocateBillTotal $allocator)
    {
    }

    /**
     * @param  array<string, int>  $values  recipient id => their weight (Even:
     *                                      ignored, Shares: integer weight) or
     *                                      amount in cents (Amounts)
     */
    public function handle(BillItem $item, BillItemSplitMode $mode, array $values): void
    {
        $splits = match ($mode) {
            BillItemSplitMode::Even => $this->byWeight($item, array_fill_keys(array_keys($values), 1)),
            BillItemSplitMode::Shares => $this->byWeight($item, $values),
            BillItemSplitMode::Amounts => $this->byAmount($item, $values),
        };

        DB::transaction(function () use ($item, $splits): void {
            $item->splits()->delete();

            if ($splits !== []) {
                $item->splits()->createMany($splits);
            }
        });
    }

    /**
     * Divide the whole item total by weight with the largest-remainder method,
     * so the splits always sum to exactly the item's total.
     *
     * @param  array<string, int>  $weights
     * @return array<int, array{recipient_id: string, amount_cents: int, shares: int}>
     */
    private function byWeight(BillItem $item, array $weights): array
    {
        $weights = array_filter($weights, fn (int $weight): bool => $weight > 0);

        if ($weights === []) {
            return [];
        }

        $amounts = $this->allocator->allocate($item->total_cents, $weights);

        return array_map(
            fn (string $recipientId): array => [
                'recipient_id' => $recipientId,
                'amount_cents' => $amounts[$recipientId],
                'shares' => $weights[$recipientId],
            ],
            array_keys($weights),
        );
    }

    /**
     * Take the amounts as given. They may add up to less than the item —
     * whatever is left over is the owner's, like an unassigned item — but
     * never to more, which would invent money nobody spent.
     *
     * @param  array<string, int>  $amounts
     * @return array<int, array{recipient_id: string, amount_cents: int, shares: null}>
     */
    private function byAmount(BillItem $item, array $amounts): array
    {
        $amounts = array_filter($amounts, fn (int $cents): bool => $cents !== 0);

        if (array_sum($amounts) > max($item->total_cents, 0) || min($amounts ?: [0]) < 0) {
            throw new InvalidArgumentException('Split amounts must be positive and cannot add up to more than the item.');
        }

        return array_map(
            fn (string $recipientId): array => [
                'recipient_id' => $recipientId,
                'amount_cents' => $amounts[$recipientId],
                'shares' => null,
            ],
            array_keys($amounts),
        );
    }
}
