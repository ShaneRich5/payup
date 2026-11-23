<?php

use App\Actions\AllocateBillTotal;
use App\Models\Bill;

function allocator(): AllocateBillTotal
{
    return new AllocateBillTotal;
}

test('a bill with nothing on top of its items asks each recipient for their items', function () {
    $bill = Bill::factory()->create(['subtotal_cents' => 5000, 'total_cents' => 5000]);

    $amounts = allocator()->handle($bill, ['alex' => 3000, 'sam' => 2000]);

    expect($amounts)->toBe(['alex' => 3000, 'sam' => 2000]);
});

test('a bill-level fee is split in proportion to what each person ordered', function () {
    // 50.00 of items plus a 10.00 delivery fee.
    $bill = Bill::factory()->create(['subtotal_cents' => 5000, 'total_cents' => 6000]);

    $amounts = allocator()->handle($bill, ['alex' => 3000, 'sam' => 2000]);

    expect($amounts)->toBe(['alex' => 3600, 'sam' => 2400]);
    expect(array_sum($amounts))->toBe($bill->total_cents);
});

test('an uneven allocation loses no cent and invents none', function () {
    // 30.00 of items plus 10.00 of tax and fees, split three ways evenly.
    $bill = Bill::factory()->create(['subtotal_cents' => 3000, 'total_cents' => 4000]);

    $amounts = allocator()->handle($bill, ['alex' => 1000, 'blair' => 1000, 'casey' => 1000]);

    expect(array_sum($amounts))->toBe(4000);
    expect(array_values($amounts))->toEqualCanonicalizing([1334, 1333, 1333]);
});

test('the extra cent goes to the same person every time the same split is run', function () {
    $bill = Bill::factory()->create(['subtotal_cents' => 3000, 'total_cents' => 4000]);

    $first = allocator()->handle($bill, ['alex' => 1000, 'blair' => 1000, 'casey' => 1000]);
    $reordered = allocator()->handle($bill, ['casey' => 1000, 'blair' => 1000, 'alex' => 1000]);

    expect($reordered['alex'])->toBe($first['alex']);
    expect($reordered['blair'])->toBe($first['blair']);
    expect($reordered['casey'])->toBe($first['casey']);
});

test('a bill-level discount is allocated the same way a fee is', function () {
    // 100.00 of items less a 10.00 promo.
    $bill = Bill::factory()->create(['subtotal_cents' => 10000, 'total_cents' => 9000]);

    $amounts = allocator()->handle($bill, ['alex' => 6000, 'sam' => 4000]);

    expect($amounts)->toBe(['alex' => 5400, 'sam' => 3600]);
    expect(array_sum($amounts))->toBe(9000);
});

test('an uneven discount still sums exactly to the bill total', function () {
    // 30.00 of items less a 1.00 promo, three ways.
    $bill = Bill::factory()->create(['subtotal_cents' => 3000, 'total_cents' => 2900]);

    $amounts = allocator()->handle($bill, ['alex' => 1000, 'blair' => 1000, 'casey' => 1000]);

    expect(array_sum($amounts))->toBe(2900);
    expect(array_values($amounts))->toEqualCanonicalizing([967, 967, 966]);
});

test('a fee on a bill where nobody was assigned an item is split equally', function () {
    $bill = Bill::factory()->create(['subtotal_cents' => 0, 'total_cents' => 1000]);

    $amounts = allocator()->handle($bill, ['alex' => 0, 'blair' => 0, 'casey' => 0]);

    expect(array_sum($amounts))->toBe(1000);
    expect(array_values($amounts))->toEqualCanonicalizing([334, 333, 333]);
});

test('a single recipient is asked for the whole bill', function () {
    $bill = Bill::factory()->create(['subtotal_cents' => 5000, 'total_cents' => 6117]);

    expect(allocator()->handle($bill, ['alex' => 5000]))->toBe(['alex' => 6117]);
});

test('a bill with no recipients allocates nothing', function () {
    $bill = Bill::factory()->create(['subtotal_cents' => 5000, 'total_cents' => 6000]);

    expect(allocator()->handle($bill, []))->toBe([]);
});

test('an even split of any amount loses no cent and is never more than a cent apart', function (int $totalCents, int $people) {
    $shares = allocator()->allocate($totalCents, array_fill_keys(range(1, $people), 1));

    expect(array_sum($shares))->toBe($totalCents);
    expect(max($shares) - min($shares))->toBeLessThanOrEqual(1);
})->with([1, 99, 1000, 1001, 12345])->with([1, 2, 3, 4, 7]);

test('a single person on an item gets all of it, with nothing left to round', function () {
    expect(allocator()->allocate(1999, ['alex' => 1]))->toBe(['alex' => 1999]);
});
