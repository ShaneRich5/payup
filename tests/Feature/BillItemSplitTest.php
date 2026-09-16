<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('guests cannot assign items', function () {
    $bill = Bill::factory()->create();
    $item = BillItem::factory()->for($bill)->create();
    $recipient = Recipient::factory()->create();
    $bill->recipients()->attach($recipient);

    $this->patch(route('bills.items.splits.update', [$bill, $item]), [
        'recipient_ids' => [$recipient->id],
    ])->assertRedirect(route('login'));

    $this->assertDatabaseCount('bill_item_splits', 0);
});

test('assigning an item splits its total evenly, to the cent', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipients = Recipient::factory()->for($user, 'owner')->count(3)->create();
    $bill->recipients()->attach($recipients);

    $response = $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => $recipients->pluck('id')->all()],
    );

    $response->assertSessionHasNoErrors()->assertRedirect();

    $amounts = BillItemSplit::pluck('amount_cents');

    expect($amounts)->toHaveCount(3);
    expect($amounts->sum())->toBe(1000);
    expect($amounts->values()->all())->toEqualCanonicalizing([334, 333, 333]);
});

test('reassigning an item replaces who was on it', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => [$alex->id]],
    );

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => [$jordan->id]],
    );

    $split = BillItemSplit::sole();

    expect($split->recipient_id)->toBe($jordan->id);
    expect($split->amount_cents)->toBe(1000);
});

test('an empty list unassigns the item', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => [$recipient->id]],
    );

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => []],
    )->assertSessionHasNoErrors();

    $this->assertDatabaseCount('bill_item_splits', 0);
});

test('someone who is not on the bill cannot be assigned an item', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create();
    $stranger = Recipient::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => [$stranger->id]],
    )->assertSessionHasErrors('recipient_ids.0');

    $this->assertDatabaseCount('bill_item_splits', 0);
});

test('an item on someone else\'s bill cannot be assigned', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->create();
    $item = BillItem::factory()->for($bill)->create();
    $recipient = Recipient::factory()->create();
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => [$recipient->id]],
    )->assertNotFound();

    $this->assertDatabaseCount('bill_item_splits', 0);
});

test('an item belonging to another bill is not found', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $otherBill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($otherBill)->create();

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => []],
    )->assertNotFound();
});

test('the assignment page shows the bill\'s items and recipients', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);
    BillItemSplit::factory()->for($item, 'billItem')->for($recipient)->create(['amount_cents' => 1000]);

    $response = $this->actingAs($user)->get(route('bills.splits.index', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/splits')
            ->has('bill.items', 1)
            ->has('bill.recipients', 1)
            ->where('bill.items.0.splits.0.amount_cents', 1000)
    );
});

test('the assignment page for someone else\'s bill is not found', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->create();

    $this->actingAs($user)->get(route('bills.splits.index', $bill))->assertNotFound();
});
