<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\Recipient;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

/**
 * A bill as the mobile app submits it: dollars in, like the web form.
 *
 * @return array<string, mixed>
 */
function apiBillPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Dinner at Nopa',
        'occurred_on' => '2026-11-01',
        'tax' => '2.00',
        'tip' => '3.00',
        'items' => [
            ['description' => 'Carbonara', 'quantity' => 1, 'unit_price' => '12.00', 'modifiers' => [
                ['description' => 'Extra guanciale', 'amount' => '1.50'],
            ]],
            ['description' => 'Tiramisu', 'quantity' => 2, 'unit_price' => '4.50'],
        ],
        'modifiers' => [
            ['name' => 'Service', 'calculation_type' => 'percentage', 'operation' => 'add', 'stage_applied_to' => 'post_total', 'value' => '10'],
        ],
    ], $overrides);
}

test('bills need a token', function () {
    $this->getJson(route('api.v1.bills.index'))->assertUnauthorized();
});

test('a bill is created from dollars and comes back in cents', function () {
    Sanctum::actingAs(User::factory()->create());

    $response = $this->postJson(route('api.v1.bills.store'), apiBillPayload())->assertCreated();

    // 13.50 + 9.00 = 22.50; 10% service on 22.50 = 2.25; + 2.00 tax + 3.00 tip
    $response
        ->assertJsonPath('data.title', 'Dinner at Nopa')
        ->assertJsonPath('data.subtotal_cents', 2250)
        ->assertJsonPath('data.total_cents', 2975)
        ->assertJsonPath('data.unassigned_cents', 2250)
        ->assertJsonPath('data.locked', false)
        ->assertJsonPath('data.items.0.total_cents', 1350)
        ->assertJsonPath('data.items.0.modifiers.0.amount_cents', 150)
        ->assertJsonPath('data.items.1.unit_price_cents', 450)
        ->assertJsonPath('data.modifiers.0.value', '10')
        ->assertJsonPath('data.modifiers.0.amount_cents', 225)
        ->assertJsonPath('data.recipients', []);
});

test('an invalid bill is a 422 with field errors', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.bills.store'), apiBillPayload(['items' => []]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});

test('the list shows only the user\'s bills, with counts and the lock flag', function () {
    $user = User::factory()->create();
    $open = Bill::factory()->for($user, 'owner')->create(['occurred_on' => '2026-11-02']);
    $locked = Bill::factory()->for($user, 'owner')->create(['occurred_on' => '2026-11-01']);
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $locked->recipients()->attach($recipient);
    PaymentRequest::factory()->for($locked)->for($recipient)->for($user, 'owner')->create();
    Bill::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.bills.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $open->id)
        ->assertJsonPath('data.0.locked', false)
        ->assertJsonPath('data.1.id', $locked->id)
        ->assertJsonPath('data.1.locked', true)
        ->assertJsonPath('data.1.recipient_count', 1)
        ->assertJsonMissingPath('data.0.items');
});

test('another user\'s bill is a 404, for reading and for writing', function () {
    $bill = Bill::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.bills.show', $bill))->assertNotFound();
    $this->patchJson(route('api.v1.bills.update', $bill), apiBillPayload())->assertNotFound();
});

test('updating replaces the bill\'s items and recalculates its totals', function () {
    Sanctum::actingAs(User::factory()->create());
    $id = $this->postJson(route('api.v1.bills.store'), apiBillPayload())->json('data.id');

    $this->patchJson(route('api.v1.bills.update', $id), apiBillPayload([
        'tax' => '0',
        'tip' => '0',
        'items' => [['description' => 'Pizza', 'quantity' => 1, 'unit_price' => '20.00']],
        'modifiers' => [],
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.description', 'Pizza')
        ->assertJsonPath('data.total_cents', 2000);
});

test('a locked bill refuses edits with a 403 the app can branch on', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);
    PaymentRequest::factory()->for($bill)->for($recipient)->for($user, 'owner')->create();

    Sanctum::actingAs($user);

    $this->patchJson(route('api.v1.bills.update', $bill), apiBillPayload())
        ->assertForbidden()
        ->assertJsonPath('code', 'bill_locked')
        ->assertJsonStructure(['message', 'code']);

    $this->getJson(route('api.v1.bills.show', $bill))
        ->assertOk()
        ->assertJsonPath('data.locked', true);
});
