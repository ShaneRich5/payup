<?php

use App\Models\Bill;
use App\Models\LineItem;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

function billPayload(array $overrides = []): array
{
    return array_merge([
        'merchant_name' => 'Tartine',
        'occurred_on' => now()->toDateString(),
        'line_items' => [
            ['name' => 'Steak', 'quantity' => 2, 'unit_price' => '25.99'],
            ['name' => 'Sparkling water', 'quantity' => 1, 'unit_price' => '3.50'],
        ],
    ], $overrides);
}

test('guests are redirected to the login page from the new bill form', function () {
    $response = $this->get(route('bills.create'));

    $response->assertRedirect(route('login'));
});

test('guests cannot create a bill', function () {
    $response = $this->post(route('bills.store'), billPayload());

    $response->assertRedirect(route('login'));
    $this->assertDatabaseCount('bills', 0);
});

test('the new bill form is displayed', function () {
    $response = $this->actingAs(User::factory()->create())
        ->get(route('bills.create'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('bills/create')
    );
});

test('a bill is created with its line items', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post(route('bills.store'), billPayload());

    $bill = Bill::sole();

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    expect($bill->organizer_user_id)->toBe($user->id);
    expect($bill->merchant_name)->toBe('Tartine');
    expect($bill->currency)->toBe('USD');

    $this->assertDatabaseCount('line_items', 2);
    $this->assertDatabaseHas('line_items', [
        'bill_id' => $bill->id,
        'name' => 'Steak',
        'quantity' => 2,
        'unit_price_cents' => 2599,
    ]);
    $this->assertDatabaseHas('line_items', [
        'bill_id' => $bill->id,
        'name' => 'Sparkling water',
        'quantity' => 1,
        'unit_price_cents' => 350,
    ]);
});

test('a price entered in dollars is stored as whole cents', function (string $entered, int $expected) {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'line_items' => [
                ['name' => 'Item', 'quantity' => 1, 'unit_price' => $entered],
            ],
        ]))
        ->assertSessionHasNoErrors();

    expect(LineItem::sole()->unit_price_cents)->toBe($expected);
})->with([
    'two decimals' => ['12.35', 1235],
    'one decimal' => ['7.1', 710],
    'no decimals' => ['100', 10000],
    'cents only' => ['0.05', 5],
    'zero' => ['0', 0],
    'largest allowed' => ['99999.99', 9999999],
]);

test('a bill requires a merchant, a date, and at least one item', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), []);

    $response->assertInvalid(['merchant_name', 'occurred_on', 'line_items']);
    $this->assertDatabaseCount('bills', 0);
});

test('a bill dated in the future is rejected', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'occurred_on' => now()->addDay()->toDateString(),
        ]));

    $response->assertInvalid(['occurred_on']);
    $this->assertDatabaseCount('bills', 0);
});

test('a price with more than two decimal places is rejected', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'line_items' => [
                ['name' => 'Item', 'quantity' => 1, 'unit_price' => '12.345'],
            ],
        ]));

    $response->assertInvalid(['line_items.0.unit_price']);
    $this->assertDatabaseCount('bills', 0);
});

test('a quantity below one is rejected', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'line_items' => [
                ['name' => 'Item', 'quantity' => 0, 'unit_price' => '12.00'],
            ],
        ]));

    $response->assertInvalid(['line_items.0.quantity']);
    $this->assertDatabaseCount('bills', 0);
});

test('no line items are saved when the bill fails validation', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'merchant_name' => '',
        ]));

    $this->assertDatabaseCount('bills', 0);
    $this->assertDatabaseCount('line_items', 0);
});

test('the bill list excludes bills organized by other users', function () {
    $user = User::factory()->create();
    Bill::factory()->for($user, 'organizer')->create(['merchant_name' => 'Mine']);
    Bill::factory()->create(['merchant_name' => 'Someone else']);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/index')
            ->has('bills', 1)
            ->where('bills.0.merchant_name', 'Mine')
    );
});

test('the bill list reports each subtotal from its line items', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    LineItem::factory()->for($bill)->create(['quantity' => 3, 'unit_price_cents' => 450]);
    LineItem::factory()->for($bill)->create(['quantity' => 1, 'unit_price_cents' => 1200]);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('bills.0.subtotal_cents', 2550)
            ->where('bills.0.item_count', 2)
    );
});

test('guests are redirected to the login page from a bill', function () {
    $bill = Bill::factory()->create();

    $this->get(route('bills.show', $bill))->assertRedirect(route('login'));
    $this->get(route('bills.edit', $bill))->assertRedirect(route('login'));
    $this->patch(route('bills.update', $bill), billPayload())->assertRedirect(route('login'));
});

test('a bill shows its line items and subtotal', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create(['merchant_name' => 'Zuni Cafe']);
    LineItem::factory()->for($bill)->create([
        'name' => 'Roast chicken',
        'quantity' => 2,
        'unit_price_cents' => 3200,
    ]);

    $response = $this->actingAs($user)->get(route('bills.show', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/show')
            ->where('bill.merchant_name', 'Zuni Cafe')
            ->where('bill.subtotal_cents', 6400)
            ->has('bill.line_items', 1)
            ->where('bill.line_items.0.total_cents', 6400)
    );
});

test('the edit form is prefilled with prices in dollars', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    LineItem::factory()->for($bill)->create(['quantity' => 2, 'unit_price_cents' => 2599]);

    $response = $this->actingAs($user)->get(route('bills.edit', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/edit')
            ->where('bill.line_items.0.unit_price', '25.99')
            ->where('bill.line_items.0.quantity', '2')
    );
});

test('a bill is updated and its line items replaced', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create(['merchant_name' => 'Old name']);
    $removed = LineItem::factory()->for($bill)->create(['name' => 'Removed item']);

    $response = $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'merchant_name' => 'New name',
    ]));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    expect($bill->refresh()->merchant_name)->toBe('New name');

    $this->assertModelMissing($removed);
    $this->assertDatabaseCount('line_items', 2);
    $this->assertDatabaseHas('line_items', [
        'bill_id' => $bill->id,
        'name' => 'Steak',
        'unit_price_cents' => 2599,
    ]);
});

test('an invalid update leaves the bill and its line items untouched', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create(['merchant_name' => 'Unchanged']);
    $lineItem = LineItem::factory()->for($bill)->create(['name' => 'Untouched item']);

    $response = $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'line_items' => [['name' => 'Item', 'quantity' => 1, 'unit_price' => '1.234']],
    ]));

    $response->assertInvalid(['line_items.0.unit_price']);

    expect($bill->refresh()->merchant_name)->toBe('Unchanged');
    $this->assertModelExists($lineItem);
    $this->assertDatabaseCount('line_items', 1);
});

test('a bill organized by another user is not found', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();

    $this->actingAs($user)->get(route('bills.show', $other))->assertNotFound();
    $this->actingAs($user)->get(route('bills.edit', $other))->assertNotFound();
    $this->actingAs($user)
        ->patch(route('bills.update', $other), billPayload(['merchant_name' => 'Hijacked']))
        ->assertNotFound();

    expect($other->refresh()->merchant_name)->not->toBe('Hijacked');
});

test('a bill id that does not exist is not found', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('bills.show', Str::ulid()))
        ->assertNotFound();
});

test('a bill url never exposes a sequential id', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();

    expect($bill->id)->toBeString();
    expect(Str::isUlid($bill->id))->toBeTrue();
    expect(route('bills.show', $bill))->toContain($bill->id);
});

test('an id that is not a ulid does not match the route', function () {
    $this->actingAs(User::factory()->create())
        ->get('/bills/1')
        ->assertNotFound();
});

test('the organizer is added as a participant linked to their account', function () {
    $user = User::factory()->create(['name' => 'Shane']);

    $this->actingAs($user)
        ->post(route('bills.store'), billPayload())
        ->assertSessionHasNoErrors();

    $participant = Bill::sole()->participants()->sole();

    expect($participant->user_id)->toBe($user->id);
    expect($participant->display_name)->toBe('Shane');
    expect($participant->isGuest())->toBeFalse();
});

test('the bill list counts the people on each bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    Participant::factory()->for($bill)->count(3)->create();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page->where('bills.0.participant_count', 3)
    );
});

test('a bill shows who is splitting it', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    Participant::factory()->for($bill)->create(['display_name' => 'Alex']);
    Participant::factory()->for($bill)->forUser($user)->create();

    $response = $this->actingAs($user)->get(route('bills.show', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('bill.participants', 2)
            ->where('bill.participants.0.display_name', 'Alex')
            ->where('bill.participants.0.is_guest', true)
            ->where('bill.participants.1.is_guest', false)
    );
});
