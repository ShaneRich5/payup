<?php

use App\BillModifierCalculationType;
use App\BillModifierOperation;
use App\BillModifierStage;
use App\Models\Bill;
use App\Models\BillModifier;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

/**
 * A bill payload with no tax, no tip, and one $100 item, so a modifier's
 * arithmetic is the only thing under test.
 */
function modifiedBillPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Tartine',
        'occurred_on' => now()->toDateString(),
        'tax' => '0',
        'tip' => '0',
        'items' => [
            ['description' => 'Dinner', 'quantity' => 1, 'unit_price' => '100.00'],
        ],
        'modifiers' => [],
    ], $overrides);
}

function modifierPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Delivery fee',
        'calculation_type' => 'fixed',
        'operation' => 'add',
        'stage_applied_to' => 'post_total',
        'value' => '8.00',
    ], $overrides);
}

function promoDiscountPayload(string $percentage = '10'): array
{
    return modifierPayload([
        'name' => 'Promo discount',
        'calculation_type' => 'percentage',
        'operation' => 'subtract',
        'stage_applied_to' => 'pre_total',
        'value' => $percentage,
    ]);
}

test('a fixed bill modifier is stored with the amount it resolved to', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [modifierPayload()],
        ]))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole();
    $modifier = $bill->modifiers()->sole();

    expect($modifier->name)->toBe('Delivery fee');
    expect($modifier->calculation_type)->toBe(BillModifierCalculationType::Fixed);
    expect($modifier->operation)->toBe(BillModifierOperation::Add);
    expect($modifier->stage_applied_to)->toBe(BillModifierStage::PostTotal);
    expect($modifier->amount_cents)->toBe(800);
    expect($bill->subtotal_cents)->toBe(10000);
    expect($bill->total_cents)->toBe(10800);
});

test('a subtract modifier stores a negative amount and reduces the total', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [modifierPayload([
                'name' => 'Promo code',
                'operation' => 'subtract',
                'stage_applied_to' => 'pre_total',
                'value' => '5.00',
            ])],
        ]))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole();

    expect($bill->modifiers()->sole()->amount_cents)->toBe(-500);
    expect($bill->total_cents)->toBe(9500);
});

test('a pre-total percentage is measured against the item subtotal', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [promoDiscountPayload()],
        ]))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole()->load('modifiers');

    expect($bill->modifiers->sole()->amount_cents)->toBe(-1000);
    expect($bill->preTotalCents())->toBe(9000);
    expect($bill->total_cents)->toBe(9000);
});

test('a post-total percentage is measured against the pre-total, not the subtotal', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [
                promoDiscountPayload(),
                modifierPayload([
                    'name' => 'Large-party gratuity',
                    'calculation_type' => 'percentage',
                    'value' => '20',
                ]),
            ],
        ]))
        ->assertSessionHasNoErrors();

    // 20% of the discounted 90.00, not of the 100.00 subtotal.
    expect(BillModifier::where('name', 'Large-party gratuity')->sole()->amount_cents)->toBe(1800);
    expect(Bill::sole()->total_cents)->toBe(10800);
});

test('two post-total percentages do not compound with each other', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [
                modifierPayload(['name' => 'Gratuity', 'calculation_type' => 'percentage', 'value' => '20']),
                modifierPayload(['name' => 'Service charge', 'calculation_type' => 'percentage', 'value' => '10']),
            ],
        ]))
        ->assertSessionHasNoErrors();

    // Both measured against the 100.00 pre-total: 20.00 + 10.00, never 20.00 + 12.00.
    expect(BillModifier::where('name', 'Gratuity')->sole()->amount_cents)->toBe(2000);
    expect(BillModifier::where('name', 'Service charge')->sole()->amount_cents)->toBe(1000);
    expect(Bill::sole()->total_cents)->toBe(13000);
});

test('a bill with modifiers, tax, and tip totals the way the receipt reads', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'tax' => '8.10',
            'modifiers' => [
                promoDiscountPayload(),
                modifierPayload([
                    'name' => 'Large-party gratuity',
                    'calculation_type' => 'percentage',
                    'value' => '20',
                ]),
                modifierPayload(['name' => 'Delivery fee', 'value' => '8.00']),
            ],
        ]))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole()->load('modifiers');

    // 100.00 - 10.00 promo = 90.00, + 8.10 tax + 18.00 gratuity + 8.00 delivery.
    expect($bill->subtotal_cents)->toBe(10000);
    expect($bill->preTotalCents())->toBe(9000);
    expect($bill->total_cents)->toBe(12410);
    expect($bill->billLevelAmountCents())->toBe(2410);
});

test('a percentage modifier rounds to the nearest cent', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'items' => [['description' => 'Coffee', 'quantity' => 1, 'unit_price' => '3.33']],
            'modifiers' => [modifierPayload([
                'name' => 'Service charge',
                'calculation_type' => 'percentage',
                'value' => '8.25',
            ])],
        ]))
        ->assertSessionHasNoErrors();

    // 8.25% of 333 cents is 27.4725 cents.
    expect(Bill::sole()->modifiers()->sole()->amount_cents)->toBe(27);
});

test('a bill with no modifiers has a pre-total equal to its subtotal', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload(['tax' => '4.50', 'tip' => '10.00']))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole()->load('modifiers');

    expect($bill->modifiers)->toHaveCount(0);
    expect($bill->preTotalCents())->toBe($bill->subtotal_cents);
    expect($bill->total_cents)->toBe(11450);
});

test('bill modifiers are replaced wholesale when a bill is updated', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $old = BillModifier::factory()->for($bill)->create(['name' => 'Old fee']);

    $this->actingAs($user)->patch(route('bills.update', $bill), modifiedBillPayload([
        'modifiers' => [modifierPayload(['name' => 'New fee', 'value' => '3.00'])],
    ]))->assertSessionHasNoErrors();

    $this->assertModelMissing($old);

    expect($bill->refresh()->modifiers()->sole()->name)->toBe('New fee');
    expect($bill->total_cents)->toBe(10300);
});

test('removing every modifier on an update recalculates the total without them', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    BillModifier::factory()->for($bill)->create();

    $this->actingAs($user)
        ->patch(route('bills.update', $bill), modifiedBillPayload())
        ->assertSessionHasNoErrors();

    expect($bill->refresh()->modifiers()->count())->toBe(0);
    expect($bill->total_cents)->toBe(10000);
});

test('a bill modifier is removed when its bill is deleted', function () {
    $bill = Bill::factory()->create();
    $modifier = BillModifier::factory()->for($bill)->create();

    $bill->delete();

    $this->assertModelMissing($modifier);
});

test('a bill modifier requires a name, a type, a direction, a stage, and a value', function () {
    $response = $this->actingAs(User::factory()->create())->post(route('bills.store'), modifiedBillPayload([
        'modifiers' => [[
            'name' => '',
            'calculation_type' => '',
            'operation' => '',
            'stage_applied_to' => '',
            'value' => '',
        ]],
    ]));

    $response->assertInvalid([
        'modifiers.0.name',
        'modifiers.0.calculation_type',
        'modifiers.0.operation',
        'modifiers.0.stage_applied_to',
        'modifiers.0.value',
    ]);
    $this->assertDatabaseCount('bills', 0);
});

test('an unrecognized calculation type, operation, or stage is rejected', function (string $field, string $value) {
    $response = $this->actingAs(User::factory()->create())->post(route('bills.store'), modifiedBillPayload([
        'modifiers' => [modifierPayload([$field => $value])],
    ]));

    $response->assertInvalid(["modifiers.0.{$field}"]);
    $this->assertDatabaseCount('bills', 0);
})->with([
    'calculation type' => ['calculation_type', 'compound'],
    'operation' => ['operation', 'multiply'],
    'stage' => ['stage_applied_to', 'mid_total'],
]);

test('a modifier value outside the bounds for its calculation type is rejected', function (string $type, string $value) {
    $response = $this->actingAs(User::factory()->create())->post(route('bills.store'), modifiedBillPayload([
        'modifiers' => [modifierPayload(['calculation_type' => $type, 'value' => $value])],
    ]));

    $response->assertInvalid(['modifiers.0.value']);
    $this->assertDatabaseCount('bills', 0);
})->with([
    'a fixed amount with three decimal places' => ['fixed', '8.125'],
    'a fixed amount above the cap' => ['fixed', '100000.00'],
    'a percentage above 100' => ['percentage', '101'],
    'a percentage with five decimal places' => ['percentage', '8.12345'],
    'a negative value' => ['fixed', '-5.00'],
]);

test('a percentage accepts more precision than a fixed amount', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [modifierPayload(['calculation_type' => 'percentage', 'value' => '8.1250'])],
        ]))
        ->assertSessionHasNoErrors();

    expect(Bill::sole()->modifiers()->sole()->value)->toBe('8.1250');
});

test('nothing is saved when a modifier fails validation', function () {
    $this->actingAs(User::factory()->create())->post(route('bills.store'), modifiedBillPayload([
        'modifiers' => [modifierPayload(['value' => '8.125'])],
    ]));

    $this->assertDatabaseCount('bills', 0);
    $this->assertDatabaseCount('bill_items', 0);
    $this->assertDatabaseCount('bill_modifiers', 0);
});

test('modifiers keep the order they were submitted in', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), modifiedBillPayload([
            'modifiers' => [
                modifierPayload(['name' => 'First']),
                modifierPayload(['name' => 'Second']),
                modifierPayload(['name' => 'Third']),
            ],
        ]))
        ->assertSessionHasNoErrors();

    $modifiers = Bill::sole()->modifiers;

    expect($modifiers->pluck('name')->all())->toBe(['First', 'Second', 'Third']);
    expect($modifiers->pluck('sort_order')->all())->toBe([0, 1, 2]);
});

test('a bill shows its modifiers and its pre-total', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'subtotal_cents' => 10000,
        'total_cents' => 9000,
    ]);
    BillModifier::factory()->for($bill)->discount()->create(['amount_cents' => -1000]);

    $response = $this->actingAs($user)->get(route('bills.show', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('bill.modifiers', 1)
            ->where('bill.modifiers.0.name', 'Promo discount')
            ->where('bill.modifiers.0.calculation_type', 'percentage')
            ->where('bill.modifiers.0.operation', 'subtract')
            ->where('bill.modifiers.0.value', '10')
            ->where('bill.modifiers.0.amount_cents', -1000)
            ->where('bill.pre_total_cents', 9000)
    );
});

test('the edit form prefills modifier values for each calculation type', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    BillModifier::factory()->for($bill)->create(['name' => 'Delivery fee', 'sort_order' => 0]);
    BillModifier::factory()->for($bill)->gratuity(18.5)->create(['sort_order' => 1]);

    $response = $this->actingAs($user)->get(route('bills.edit', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('bill.modifiers.0.calculation_type', 'fixed')
            ->where('bill.modifiers.0.value', '8.00')
            ->where('bill.modifiers.1.calculation_type', 'percentage')
            ->where('bill.modifiers.1.value', '18.5')
    );
});

test('a bill owned by another user cannot have modifiers written to it', function () {
    $other = Bill::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('bills.update', $other), modifiedBillPayload([
            'modifiers' => [modifierPayload()],
        ]))
        ->assertNotFound();

    $this->assertDatabaseCount('bill_modifiers', 0);
});
