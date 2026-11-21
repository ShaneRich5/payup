<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * A bill with one $10.00 item and nothing else, owned by `$user`.
 *
 * @return array{0: Bill, 1: BillItem}
 */
function apiBillWithOneItem(User $user): array
{
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 1000, 'tax_cents' => 0, 'tip_cents' => 0, 'total_cents' => 1000,
    ]);
    $item = BillItem::factory()->for($bill)->create([
        'description' => 'Shared plate', 'quantity' => 1, 'unit_price_cents' => 1000, 'total_cents' => 1000,
    ]);

    return [$bill, $item];
}

test('people are added by name, reusing the address book, and the owner can add themselves', function () {
    $user = User::factory()->create(['name' => 'Shane']);
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);
    [$bill] = apiBillWithOneItem($user);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertOk()
        ->assertJsonCount(1, 'data.recipients');

    $this->postJson(route('api.v1.bills.recipients.store-self', $bill))
        ->assertOk()
        ->assertJsonCount(2, 'data.recipients')
        ->assertJsonPath('data.recipients.0.is_self', true)
        ->assertJsonPath('data.recipients.1.name', 'Alex');

    expect($user->recipients()->where('name', 'Alex')->count())->toBe(1);
});

test('the same person cannot be added to a bill twice', function () {
    $user = User::factory()->create();
    [$bill] = apiBillWithOneItem($user);
    $bill->recipients()->attach(Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']));
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

test('an item splits evenly, by shares, and by exact amounts', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $sam = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach([$alex->id, $sam->id]);
    Sanctum::actingAs($user);

    $even = $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), [
        'recipient_ids' => [$alex->id, $sam->id],
    ])->assertOk();

    expect(collect($even->json('data.items.0.splits'))->sum('amount_cents'))->toBe(1000)
        ->and($even->json('data.unassigned_cents'))->toBe(0);

    $shares = $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), [
        'mode' => 'shares',
        'splits' => [['recipient_id' => $alex->id, 'shares' => 3], ['recipient_id' => $sam->id, 'shares' => 1]],
    ])->assertOk();

    expect(collect($shares->json('data.items.0.splits'))->pluck('amount_cents', 'recipient_id')->all())
        ->toBe([$alex->id => 750, $sam->id => 250]);

    $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), [
        'mode' => 'amounts',
        'splits' => [['recipient_id' => $alex->id, 'amount' => '4.00'], ['recipient_id' => $sam->id, 'amount' => '5.00']],
    ])
        ->assertOk()
        ->assertJsonPath('data.unassigned_cents', 100)
        ->assertJsonPath('data.recipients.0.allocated_cents', 400);
});

test('exact amounts over the item total are rejected', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($alex);
    Sanctum::actingAs($user);

    $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), [
        'mode' => 'amounts',
        'splits' => [['recipient_id' => $alex->id, 'amount' => '10.01']],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('splits');

    expect(BillItemSplit::count())->toBe(0);
});

test('only people on the bill can be assigned an item', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $stranger = Recipient::factory()->for($user, 'owner')->create();
    Sanctum::actingAs($user);

    $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), ['recipient_ids' => [$stranger->id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('recipient_ids.0');
});

test('clearing a split puts the item back on the owner', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($alex);
    BillItemSplit::factory()->for($item, 'billItem')->for($alex)->create(['amount_cents' => 1000]);
    Sanctum::actingAs($user);

    $this->deleteJson(route('api.v1.bills.items.split.destroy', [$bill, $item]))
        ->assertOk()
        ->assertJsonPath('data.unassigned_cents', 1000)
        ->assertJsonPath('data.items.0.splits', []);
});

test('removing someone from a bill takes their splits with them but keeps them in the address book', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($alex);
    BillItemSplit::factory()->for($item, 'billItem')->for($alex)->create(['amount_cents' => 1000]);
    Sanctum::actingAs($user);

    $this->deleteJson(route('api.v1.bills.recipients.destroy', [$bill, $alex]))
        ->assertOk()
        ->assertJsonPath('data.recipients', [])
        ->assertJsonPath('data.unassigned_cents', 1000);

    expect(BillItemSplit::count())->toBe(0)
        ->and($alex->fresh())->not->toBeNull();
});

test('a locked bill refuses changes to its people and splits', function () {
    $user = User::factory()->create();
    [$bill, $item] = apiBillWithOneItem($user);
    $alex = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($alex);
    PaymentRequest::factory()->for($bill)->for($alex)->for($user, 'owner')->create();
    Sanctum::actingAs($user);

    $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), ['recipient_ids' => [$alex->id]])
        ->assertForbidden()
        ->assertJsonPath('code', 'bill_locked');
    $this->deleteJson(route('api.v1.bills.items.split.destroy', [$bill, $item]))->assertForbidden();
    $this->postJson(route('api.v1.bills.recipients.store', $bill), ['name' => 'Sam'])->assertForbidden();
    $this->postJson(route('api.v1.bills.recipients.store-self', $bill))->assertForbidden();
    $this->deleteJson(route('api.v1.bills.recipients.destroy', [$bill, $alex]))->assertForbidden();
});

test('another user\'s bill is a 404 for its people and splits', function () {
    [$bill, $item] = apiBillWithOneItem(User::factory()->create());
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.bills.recipients.store', $bill), ['name' => 'Sam'])->assertNotFound();
    $this->putJson(route('api.v1.bills.items.split.update', [$bill, $item]), ['recipient_ids' => []])->assertNotFound();
});
