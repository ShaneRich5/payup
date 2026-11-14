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

test('an even split records one share per person', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipients = Recipient::factory()->for($user, 'owner')->count(2)->create();
    $bill->recipients()->attach($recipients);

    $this->actingAs($user)->patch(
        route('bills.items.splits.update', [$bill, $item]),
        ['recipient_ids' => $recipients->pluck('id')->all()],
    )->assertSessionHasNoErrors();

    expect(BillItemSplit::pluck('shares')->all())->toBe([1, 1]);
});

test('an item is split by shares, to the cent', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => 'shares',
        'splits' => [
            ['recipient_id' => $alex->id, 'shares' => 2],
            ['recipient_id' => $jordan->id, 'shares' => 1],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $alexSplit = BillItemSplit::where('recipient_id', $alex->id)->sole();
    $jordanSplit = BillItemSplit::where('recipient_id', $jordan->id)->sole();

    expect($alexSplit->amount_cents)->toBe(667);
    expect($alexSplit->shares)->toBe(2);
    expect($jordanSplit->amount_cents)->toBe(333);
});

test('a person given zero shares is left off the item', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 900]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => 'shares',
        'splits' => [
            ['recipient_id' => $alex->id, 'shares' => 3],
            ['recipient_id' => $jordan->id, 'shares' => 0],
        ],
    ])->assertSessionHasNoErrors();

    expect(BillItemSplit::sole()->recipient_id)->toBe($alex->id);
    expect(BillItemSplit::sole()->amount_cents)->toBe(900);
});

test('an item is split by exact amounts, leaving any shortfall to the owner', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['subtotal_cents' => 1000, 'total_cents' => 1000]);
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => 'amounts',
        'splits' => [
            ['recipient_id' => $alex->id, 'amount' => '4.00'],
            ['recipient_id' => $jordan->id, 'amount' => '5.50'],
        ],
    ])->assertSessionHasNoErrors();

    expect(BillItemSplit::where('recipient_id', $alex->id)->sole()->amount_cents)->toBe(400);
    expect(BillItemSplit::where('recipient_id', $jordan->id)->sole()->shares)->toBeNull();

    $this->actingAs($user)->get(route('bills.show', $bill))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('bill.unassigned_cents', 50));
});

test('exact amounts cannot add up to more than the item', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    [$alex, $jordan] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$alex->id, $jordan->id]);
    $item->splits()->create(['recipient_id' => $alex->id, 'amount_cents' => 1000, 'shares' => 1]);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => 'amounts',
        'splits' => [
            ['recipient_id' => $alex->id, 'amount' => '6.00'],
            ['recipient_id' => $jordan->id, 'amount' => '4.01'],
        ],
    ])->assertSessionHasErrors('splits');

    expect(BillItemSplit::sole()->amount_cents)->toBe(1000);
});

test('an uneven split rejects invalid shares and amounts', function (string $mode, array $split) {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => $mode,
        'splits' => [['recipient_id' => $recipient->id, ...$split]],
    ])->assertSessionHasErrors();

    $this->assertDatabaseCount('bill_item_splits', 0);
})->with([
    'fractional shares' => ['shares', ['shares' => 1.5]],
    'negative shares' => ['shares', ['shares' => -1]],
    'negative amount' => ['amounts', ['amount' => '-1.00']],
    'sub-cent amount' => ['amounts', ['amount' => '1.005']],
    'unknown mode' => ['halves', ['shares' => 1]],
]);

test('an uneven split cannot name someone who is not on the bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    $stranger = Recipient::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->patch(route('bills.items.splits.update', [$bill, $item]), [
        'mode' => 'shares',
        'splits' => [['recipient_id' => $stranger->id, 'shares' => 1]],
    ])->assertSessionHasErrors('splits.0.recipient_id');

    $this->assertDatabaseCount('bill_item_splits', 0);
});
