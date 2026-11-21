<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * @param  array<int, BillItem|array<string, mixed>>  $items  a saved item is submitted with its id, as the edit form sends it
 */
function editBillPayload(array $items, array $overrides = []): array
{
    return array_merge([
        'title' => 'Tartine',
        'occurred_on' => now()->toDateString(),
        'items' => array_map(fn (BillItem|array $item): array => $item instanceof BillItem ? [
            'id' => $item->id,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price' => number_format($item->unit_price_cents / 100, 2, '.', ''),
        ] : $item, $items),
    ], $overrides);
}

/**
 * @return array<int, array{id: string, bill_item_id: string, recipient_id: string, amount_cents: int, shares: int|null}>
 */
function storedSplits(BillItem $item): array
{
    return BillItemSplit::where('bill_item_id', $item->id)
        ->orderBy('id')
        ->get(['id', 'bill_item_id', 'recipient_id', 'amount_cents', 'shares'])
        ->toArray();
}

test('editing only the title keeps every item\'s splits', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['title' => 'Old name']);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $steak = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 1000, 'total_cents' => 1000]);
    $water = BillItem::factory()->for($bill)->create(['quantity' => 2, 'unit_price_cents' => 350, 'total_cents' => 700]);
    BillItemSplit::factory()->for($steak)->for($alex)->create(['amount_cents' => 667, 'shares' => 2]);
    BillItemSplit::factory()->for($steak)->for($jordan)->create(['amount_cents' => 333, 'shares' => 1]);
    BillItemSplit::factory()->for($water)->for($jordan)->create(['amount_cents' => 400, 'shares' => null]);
    $steakSplits = storedSplits($steak);
    $waterSplits = storedSplits($water);

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), editBillPayload([$steak, $water], ['title' => 'New name']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    expect($bill->refresh()->title)->toBe('New name');
    expect(storedSplits($steak))->toBe($steakSplits);
    expect(storedSplits($water))->toBe($waterSplits);
});

test('changing an item\'s price re-resolves its even and shares splits and leaves other items alone', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $pizza = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 1000, 'total_cents' => 1000]);
    $wine = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 900, 'total_cents' => 900]);
    $salad = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 800, 'total_cents' => 800]);
    BillItemSplit::factory()->for($pizza)->for($alex)->create(['amount_cents' => 500, 'shares' => 1]);
    BillItemSplit::factory()->for($pizza)->for($jordan)->create(['amount_cents' => 500, 'shares' => 1]);
    BillItemSplit::factory()->for($wine)->for($alex)->create(['amount_cents' => 600, 'shares' => 2]);
    BillItemSplit::factory()->for($wine)->for($jordan)->create(['amount_cents' => 300, 'shares' => 1]);
    BillItemSplit::factory()->for($salad)->for($alex)->create(['amount_cents' => 400, 'shares' => 1]);
    BillItemSplit::factory()->for($salad)->for($jordan)->create(['amount_cents' => 400, 'shares' => 1]);
    $saladSplits = storedSplits($salad);

    $payload = editBillPayload([$pizza, $wine, $salad]);
    $payload['items'][0]['unit_price'] = '10.01';
    $payload['items'][1]['unit_price'] = '15.00';

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), $payload)
        ->assertSessionHasNoErrors();

    $pizzaSplits = $pizza->splits()->get();
    expect($pizzaSplits->sum('amount_cents'))->toBe(1001);
    expect($pizzaSplits->pluck('amount_cents')->all())->toEqualCanonicalizing([501, 500]);
    expect($pizzaSplits->pluck('shares')->all())->toBe([1, 1]);

    expect($wine->splits()->where('recipient_id', $alex->id)->sole()->only('amount_cents', 'shares'))
        ->toBe(['amount_cents' => 1000, 'shares' => 2]);
    expect($wine->splits()->where('recipient_id', $jordan->id)->sole()->only('amount_cents', 'shares'))
        ->toBe(['amount_cents' => 500, 'shares' => 1]);

    expect(storedSplits($salad))->toBe($saladSplits);
});

test('exact-amount splits survive a price increase', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $item = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 1000, 'total_cents' => 1000]);
    BillItemSplit::factory()->for($item)->for($alex)->create(['amount_cents' => 400, 'shares' => null]);
    BillItemSplit::factory()->for($item)->for($jordan)->create(['amount_cents' => 550, 'shares' => null]);
    $splits = storedSplits($item);

    $payload = editBillPayload([$item]);
    $payload['items'][0]['unit_price'] = '12.00';

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), $payload)
        ->assertSessionHasNoErrors();

    expect($item->refresh()->total_cents)->toBe(1200);
    expect(storedSplits($item))->toBe($splits);
});

test('exact-amount splits are cleared when the new total drops below their sum', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $item = BillItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 1000, 'total_cents' => 1000]);
    BillItemSplit::factory()->for($item)->for($alex)->create(['amount_cents' => 400, 'shares' => null]);
    BillItemSplit::factory()->for($item)->for($jordan)->create(['amount_cents' => 550, 'shares' => null]);

    $payload = editBillPayload([$item]);
    $payload['items'][0]['unit_price'] = '9.00';

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), $payload)
        ->assertSessionHasNoErrors();

    $this->assertModelExists($item);
    expect($item->splits()->count())->toBe(0);
});

test('removing an item deletes it and its splits', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $kept = BillItem::factory()->for($bill)->create();
    $removed = BillItem::factory()->for($bill)->create();
    $removedSplit = BillItemSplit::factory()->for($removed)->for($recipient)->create();

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), editBillPayload([$kept]))
        ->assertSessionHasNoErrors();

    $this->assertModelExists($kept);
    $this->assertModelMissing($removed);
    $this->assertModelMissing($removedSplit);
});

test('an added item is created with no splits', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $existing = BillItem::factory()->for($bill)->create();
    BillItemSplit::factory()->for($existing)->for($recipient)->create();

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), editBillPayload([
            $existing,
            ['description' => 'Dessert', 'quantity' => 1, 'unit_price' => '7.00'],
        ]))
        ->assertSessionHasNoErrors();

    $added = $bill->items()->where('description', 'Dessert')->sole();

    expect($added->total_cents)->toBe(700);
    expect($added->splits()->count())->toBe(0);
    expect($existing->splits()->count())->toBe(1);
});

test('an item id from another user\'s bill is treated as a new item and never modifies the foreign item', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $ownItem = BillItem::factory()->for($bill)->create();
    $foreignItem = BillItem::factory()->create(['description' => 'Their steak', 'quantity' => 1, 'unit_price_cents' => 2500, 'total_cents' => 2500]);
    $foreignSplit = BillItemSplit::factory()->for($foreignItem)->create(['amount_cents' => 2500, 'shares' => 1]);

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), editBillPayload([
            ['id' => $foreignItem->id, 'description' => 'Hijacked', 'quantity' => 1, 'unit_price' => '1.00'],
        ]))
        ->assertSessionHasNoErrors();

    $foreignItem->refresh();
    expect($foreignItem->bill_id)->not->toBe($bill->id);
    expect($foreignItem->description)->toBe('Their steak');
    expect($foreignItem->total_cents)->toBe(2500);
    $this->assertModelExists($foreignSplit);
    expect($foreignSplit->refresh()->amount_cents)->toBe(2500);

    $this->assertModelMissing($ownItem);
    $created = $bill->items()->sole();
    expect($created->id)->not->toBe($foreignItem->id);
    expect($created->description)->toBe('Hijacked');
});

test('an item inserted between existing items keeps its submitted position', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $first = BillItem::factory()->for($bill)->create(['description' => 'Starter']);
    $last = BillItem::factory()->for($bill)->create(['description' => 'Dessert']);

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), editBillPayload([
            $first,
            ['description' => 'Main', 'quantity' => 1, 'unit_price' => '20.00'],
            $last,
        ]))
        ->assertSessionHasNoErrors();

    $this->actingAs($user)->get(route('bills.edit', $bill))->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('bill.items.0.id', $first->id)
            ->where('bill.items.0.description', 'Starter')
            ->where('bill.items.1.description', 'Main')
            ->where('bill.items.2.id', $last->id)
            ->where('bill.items.2.description', 'Dessert')
    );
});
