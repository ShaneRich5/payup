<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * A $20.00 bill: Alex had the $12.00 pasta, the owner (on the bill as
 * themselves) had the $8.00 salad. No tax, tip or fees.
 *
 * @return array{0: Bill, 1: Recipient, 2: Recipient}
 */
function apiBillReadyToSend(User $user): array
{
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 2000, 'tax_cents' => 0, 'tip_cents' => 0, 'total_cents' => 2000,
    ]);
    $pasta = BillItem::factory()->for($bill)->create(['description' => 'Pasta', 'total_cents' => 1200]);
    $salad = BillItem::factory()->for($bill)->create(['description' => 'Salad', 'total_cents' => 800]);

    $alex = Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);
    $me = $user->selfRecipient();
    $bill->recipients()->attach([$alex->id, $me->id]);

    BillItemSplit::factory()->for($pasta, 'billItem')->for($alex)->create(['amount_cents' => 1200]);
    BillItemSplit::factory()->for($salad, 'billItem')->for($me)->create(['amount_cents' => 800]);

    return [$bill, $alex, $me];
}

test('sending creates a request for everyone but the owner, and the bill locks', function () {
    $user = User::factory()->withPaymentMethod()->create();
    [$bill, $alex, $me] = apiBillReadyToSend($user);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.bills.payment-requests.store', $bill))
        ->assertCreated()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.recipient.id', $alex->id)
        ->assertJsonPath('data.0.amount_cents', 1200)
        ->assertJsonPath('data.0.status', 'sent');

    expect(PaymentRequest::where('recipient_id', $me->id)->exists())->toBeFalse()
        ->and($bill->fresh()->isLocked())->toBeTrue();
});

test('sending again with nobody left to ask is a 200 with an empty list', function () {
    $user = User::factory()->withPaymentMethod()->create();
    [$bill] = apiBillReadyToSend($user);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.bills.payment-requests.store', $bill))->assertCreated();

    $this->postJson(route('api.v1.bills.payment-requests.store', $bill))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    expect(PaymentRequest::count())->toBe(1);
});

test('a bill\'s requests list the share link and what each one is for', function () {
    $user = User::factory()->withPaymentMethod()->create();
    [$bill, $alex] = apiBillReadyToSend($user);
    Sanctum::actingAs($user);
    $this->postJson(route('api.v1.bills.payment-requests.store', $bill));

    $request = PaymentRequest::sole();

    $this->getJson(route('api.v1.bills.payment-requests.index', $bill))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.url', route('payment-requests.show', $request->token))
        ->assertJsonPath('data.0.recipient.name', 'Alex')
        ->assertJsonPath('data.0.breakdown.items.0.description', 'Pasta')
        ->assertJsonPath('data.0.breakdown.items.0.amount_cents', 1200)
        ->assertJsonPath('data.0.breakdown.extras', null)
        ->assertJsonMissing(['description' => 'Salad']);
});

test('the bill shows the owner\'s share but no request is ever made for it', function () {
    $user = User::factory()->create();
    [$bill, $alex, $me] = apiBillReadyToSend($user);
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.bills.show', $bill))
        ->assertOk()
        ->assertJsonPath('data.can_send_requests', true)
        ->assertJsonPath('data.recipients.0.id', $me->id)
        ->assertJsonPath('data.recipients.0.share_cents', 800)
        ->assertJsonPath('data.recipients.1.share_cents', 1200);
});

test('another user\'s bill requests are a 404', function () {
    [$bill] = apiBillReadyToSend(User::factory()->create());
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.bills.payment-requests.index', $bill))->assertNotFound();
    $this->postJson(route('api.v1.bills.payment-requests.store', $bill))->assertNotFound();

    expect(PaymentRequest::count())->toBe(0);
});
