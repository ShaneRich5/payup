<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemModifier;
use App\Models\Recipient;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

function billPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Tartine',
        'occurred_on' => now()->toDateString(),
        'tax' => '4.50',
        'tip' => '10.00',
        'items' => [
            ['description' => 'Steak', 'quantity' => 2, 'unit_price' => '25.99'],
            ['description' => 'Sparkling water', 'quantity' => 1, 'unit_price' => '3.50'],
        ],
    ], $overrides);
}

test('guests are redirected to the login page from the new bill form', function () {
    $this->get(route('bills.create'))->assertRedirect(route('login'));
});

test('guests cannot create a bill', function () {
    $this->post(route('bills.store'), billPayload())->assertRedirect(route('login'));

    $this->assertDatabaseCount('bills', 0);
});

test('the new bill form is displayed', function () {
    $response = $this->actingAs(User::factory()->create())
        ->get(route('bills.create'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('bills/create')
    );
});

test('a bill is created with its items', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('bills.store'), billPayload());

    $bill = Bill::sole();

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    expect($bill->owner_id)->toBe($user->id);
    expect($bill->title)->toBe('Tartine');
    expect($bill->currency)->toBe('USD');

    $this->assertDatabaseCount('bill_items', 2);
    $this->assertDatabaseHas('bill_items', [
        'bill_id' => $bill->id,
        'description' => 'Steak',
        'quantity' => 2,
        'unit_price_cents' => 2599,
        'total_cents' => 5198,
    ]);
});

test('a bill stores the totals it was created with', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload())
        ->assertSessionHasNoErrors();

    $bill = Bill::sole();

    // 2 x 25.99 + 3.50 = 55.48, plus 4.50 tax and 10.00 tip.
    expect($bill->subtotal_cents)->toBe(5548);
    expect($bill->tax_cents)->toBe(450);
    expect($bill->tip_cents)->toBe(1000);
    expect($bill->total_cents)->toBe(6998);
});

test('tax and tip default to zero when left blank', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload(['tax' => '', 'tip' => '']))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole();

    expect($bill->tax_cents)->toBe(0);
    expect($bill->tip_cents)->toBe(0);
    expect($bill->total_cents)->toBe($bill->subtotal_cents);
});

test('a price entered in dollars is stored as whole cents', function (string $entered, int $expected) {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'items' => [
                ['description' => 'Item', 'quantity' => 1, 'unit_price' => $entered],
            ],
        ]))
        ->assertSessionHasNoErrors();

    expect(BillItem::sole()->unit_price_cents)->toBe($expected);
})->with([
    'two decimals' => ['12.35', 1235],
    'one decimal' => ['7.1', 710],
    'no decimals' => ['100', 10000],
    'cents only' => ['0.05', 5],
    'zero' => ['0', 0],
    'largest allowed' => ['99999.99', 9999999],
]);

test('an item total is the unit price times the quantity', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'items' => [
                ['description' => 'Round', 'quantity' => 7, 'unit_price' => '6.25'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    expect(BillItem::sole()->total_cents)->toBe(4375);
});

test('a bill requires a name, a date, and at least one item', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), []);

    $response->assertInvalid(['title', 'occurred_on', 'items']);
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
            'items' => [
                ['description' => 'Item', 'quantity' => 1, 'unit_price' => '12.345'],
            ],
        ]));

    $response->assertInvalid(['items.0.unit_price']);
    $this->assertDatabaseCount('bills', 0);
});

test('a quantity below one is rejected', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'items' => [
                ['description' => 'Item', 'quantity' => 0, 'unit_price' => '12.00'],
            ],
        ]));

    $response->assertInvalid(['items.0.quantity']);
    $this->assertDatabaseCount('bills', 0);
});

test('no items are saved when the bill fails validation', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload(['title' => '']));

    $this->assertDatabaseCount('bills', 0);
    $this->assertDatabaseCount('bill_items', 0);
});

test('the bill list excludes bills owned by other users', function () {
    $user = User::factory()->create();
    Bill::factory()->for($user, 'owner')->create(['title' => 'Mine']);
    Bill::factory()->create(['title' => 'Someone else']);

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/index')
            ->has('bills', 1)
            ->where('bills.0.title', 'Mine')
    );
});

test('the bill list counts the items and people on each bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['total_cents' => 2550]);
    BillItem::factory()->for($bill)->count(2)->create();
    $bill->recipients()->attach(
        Recipient::factory()->for($user, 'owner')->count(3)->create()
    );

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('bills.0.item_count', 2)
            ->where('bills.0.recipient_count', 3)
            ->where('bills.0.total_cents', 2550)
    );
});

test('guests are redirected to the login page from a bill', function () {
    $bill = Bill::factory()->create();

    $this->get(route('bills.show', $bill))->assertRedirect(route('login'));
    $this->get(route('bills.edit', $bill))->assertRedirect(route('login'));
    $this->patch(route('bills.update', $bill), billPayload())->assertRedirect(route('login'));
});

test('a bill shows its items and totals', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'title' => 'Zuni Cafe',
        'subtotal_cents' => 6400,
        'tax_cents' => 500,
        'tip_cents' => 1200,
        'total_cents' => 8100,
    ]);
    BillItem::factory()->for($bill)->create([
        'description' => 'Roast chicken',
        'quantity' => 2,
        'unit_price_cents' => 3200,
        'total_cents' => 6400,
    ]);

    $response = $this->actingAs($user)->get(route('bills.show', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/show')
            ->where('bill.title', 'Zuni Cafe')
            ->where('bill.total_cents', 8100)
            ->has('bill.items', 1)
            ->where('bill.items.0.total_cents', 6400)
    );
});

test('the edit form is prefilled with amounts in dollars', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create([
        'tax_cents' => 450,
        'tip_cents' => 1000,
    ]);
    $item = BillItem::factory()->for($bill)->create([
        'quantity' => 2,
        'unit_price_cents' => 2599,
        'total_cents' => 5198,
    ]);

    $response = $this->actingAs($user)->get(route('bills.edit', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('bills/edit')
            ->where('bill.items.0.id', $item->id)
            ->where('bill.tax', '4.50')
            ->where('bill.tip', '10.00')
            ->where('bill.items.0.unit_price', '25.99')
            ->where('bill.items.0.quantity', '2')
    );
});

test('a bill is updated, its items replaced, and its totals recalculated', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['title' => 'Old name']);
    $removed = BillItem::factory()->for($bill)->create(['description' => 'Removed item']);

    $response = $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'title' => 'New name',
    ]));

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('bills.show', $bill));

    $bill->refresh();

    expect($bill->title)->toBe('New name');
    expect($bill->subtotal_cents)->toBe(5548);
    expect($bill->total_cents)->toBe(6998);

    $this->assertModelMissing($removed);
    $this->assertDatabaseCount('bill_items', 2);
});

test('an invalid update leaves the bill and its items untouched', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create(['title' => 'Unchanged']);
    $item = BillItem::factory()->for($bill)->create(['description' => 'Untouched item']);

    $response = $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'items' => [['description' => 'Item', 'quantity' => 1, 'unit_price' => '1.234']],
    ]));

    $response->assertInvalid(['items.0.unit_price']);

    expect($bill->refresh()->title)->toBe('Unchanged');
    $this->assertModelExists($item);
    $this->assertDatabaseCount('bill_items', 1);
});

test('a bill owned by another user is not found', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();

    $this->actingAs($user)->get(route('bills.show', $other))->assertNotFound();
    $this->actingAs($user)->get(route('bills.edit', $other))->assertNotFound();
    $this->actingAs($user)
        ->patch(route('bills.update', $other), billPayload(['title' => 'Hijacked']))
        ->assertNotFound();

    expect($other->refresh()->title)->not->toBe('Hijacked');
});

test('a bill id that does not exist is not found', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('bills.show', Str::ulid()))
        ->assertNotFound();
});

test('a bill url never exposes a sequential id', function () {
    $bill = Bill::factory()->create();

    expect($bill->id)->toBeString();
    expect(Str::isUlid($bill->id))->toBeTrue();
    expect(route('bills.show', $bill))->toContain($bill->id);
});

test('an id that is not a ulid does not match the route', function () {
    $this->actingAs(User::factory()->create())
        ->get('/bills/1')
        ->assertNotFound();
});

test('a bill item modifier is added and included in the item and bill totals', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('bills.store'), billPayload([
        'items' => [
            [
                'description' => 'Burger',
                'quantity' => 1,
                'unit_price' => '12.00',
                'modifiers' => [
                    ['description' => 'Extra cheese', 'amount' => '1.50'],
                ],
            ],
        ],
    ]));

    $response->assertSessionHasNoErrors();

    $item = BillItem::sole();
    $modifier = $item->modifiers()->sole();

    expect($modifier->description)->toBe('Extra cheese');
    expect($modifier->amount_cents)->toBe(150);
    expect($item->total_cents)->toBe(1350);

    $bill = Bill::sole();
    expect($bill->subtotal_cents)->toBe(1350);
});

test('a negative modifier amount discounts the item total', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('bills.store'), billPayload([
        'items' => [
            [
                'description' => 'Burger',
                'quantity' => 1,
                'unit_price' => '12.00',
                'modifiers' => [
                    ['description' => 'Loyalty discount', 'amount' => '-2.00'],
                ],
            ],
        ],
    ]))->assertSessionHasNoErrors();

    $item = BillItem::sole();

    expect($item->modifiers()->sole()->amount_cents)->toBe(-200);
    expect($item->total_cents)->toBe(1000);
});

test('an item can have multiple modifiers, all summed into its total', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('bills.store'), billPayload([
        'items' => [
            [
                'description' => 'Burger',
                'quantity' => 1,
                'unit_price' => '12.00',
                'modifiers' => [
                    ['description' => 'Extra cheese', 'amount' => '1.50'],
                    ['description' => 'Bacon', 'amount' => '2.00'],
                ],
            ],
        ],
    ]))->assertSessionHasNoErrors();

    $item = BillItem::sole();

    expect($item->modifiers)->toHaveCount(2);
    expect($item->total_cents)->toBe(1550);
});

test('an item with no modifiers totals just price times quantity', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('bills.store'), billPayload([
        'items' => [
            ['description' => 'Burger', 'quantity' => 2, 'unit_price' => '12.00'],
        ],
    ]))->assertSessionHasNoErrors();

    $item = BillItem::sole();

    expect($item->modifiers)->toHaveCount(0);
    expect($item->total_cents)->toBe(2400);
});

test('a modifier requires a description and an amount', function () {
    $response = $this->actingAs(User::factory()->create())->post(route('bills.store'), billPayload([
        'items' => [
            [
                'description' => 'Burger',
                'quantity' => 1,
                'unit_price' => '12.00',
                'modifiers' => [
                    ['description' => '', 'amount' => ''],
                ],
            ],
        ],
    ]));

    $response->assertInvalid(['items.0.modifiers.0.description', 'items.0.modifiers.0.amount']);
    $this->assertDatabaseCount('bills', 0);
});

test('a modifier amount with more than two decimal places is rejected', function () {
    $response = $this->actingAs(User::factory()->create())->post(route('bills.store'), billPayload([
        'items' => [
            [
                'description' => 'Burger',
                'quantity' => 1,
                'unit_price' => '12.00',
                'modifiers' => [
                    ['description' => 'Extra cheese', 'amount' => '1.555'],
                ],
            ],
        ],
    ]));

    $response->assertInvalid(['items.0.modifiers.0.amount']);
    $this->assertDatabaseCount('bills', 0);
});

test('modifiers are replaced wholesale when a bill is updated', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create();
    $oldModifier = BillItemModifier::factory()->for($item)->create();

    $response = $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'items' => [
            [
                'description' => 'New item',
                'quantity' => 1,
                'unit_price' => '10.00',
                'modifiers' => [
                    ['description' => 'New modifier', 'amount' => '1.00'],
                ],
            ],
        ],
    ]));

    $response->assertSessionHasNoErrors();

    $this->assertModelMissing($oldModifier);

    $newItem = $bill->items()->sole();
    $newModifier = $newItem->modifiers()->sole();

    expect($newModifier->description)->toBe('New modifier');
    expect($newItem->total_cents)->toBe(1100);
});

test('a bill item modifier is removed when its item is deleted', function () {
    $item = BillItem::factory()->create();
    $modifier = BillItemModifier::factory()->for($item)->create();

    $item->delete();

    $this->assertModelMissing($modifier);
});

test('a bill shows each item\'s modifiers', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1350]);
    BillItemModifier::factory()->for($item)->create([
        'description' => 'Extra cheese',
        'amount_cents' => 150,
    ]);

    $response = $this->actingAs($user)->get(route('bills.show', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('bill.items.0.modifiers', 1)
            ->where('bill.items.0.modifiers.0.description', 'Extra cheese')
            ->where('bill.items.0.modifiers.0.amount_cents', 150)
    );
});

test('the edit form prefills modifier amounts in dollars, including negative amounts', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create();
    BillItemModifier::factory()->for($item)->create([
        'description' => 'Discount',
        'amount_cents' => -250,
    ]);

    $response = $this->actingAs($user)->get(route('bills.edit', $bill));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('bill.items.0.modifiers.0.description', 'Discount')
            ->where('bill.items.0.modifiers.0.amount', '-2.50')
    );
});

test('a free item totals zero without disturbing the bill total', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('bills.store'), billPayload([
            'tax' => '',
            'tip' => '',
            'items' => [
                ['description' => 'Bread', 'quantity' => 2, 'unit_price' => '0.00'],
                ['description' => 'Pasta', 'quantity' => 1, 'unit_price' => '18.00'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $bill = Bill::sole();

    expect($bill->items()->where('description', 'Bread')->sole()->total_cents)->toBe(0);
    expect($bill->subtotal_cents)->toBe(1800);
    expect($bill->total_cents)->toBe(1800);
});

test('the stored total follows items as they are added and removed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('bills.store'), billPayload([
        'tax' => '',
        'tip' => '',
        'items' => [['description' => 'Pasta', 'quantity' => 1, 'unit_price' => '18.00']],
    ]));

    $bill = Bill::sole();
    expect($bill->total_cents)->toBe(1800);

    $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'tax' => '',
        'tip' => '',
        'items' => [
            ['description' => 'Pasta', 'quantity' => 1, 'unit_price' => '18.00'],
            ['description' => 'Wine', 'quantity' => 2, 'unit_price' => '12.50'],
        ],
    ]))->assertSessionHasNoErrors();

    expect($bill->refresh()->total_cents)->toBe(4300);
    expect($bill->total_cents)->toBe((int) $bill->items()->sum('total_cents'));

    $this->actingAs($user)->patch(route('bills.update', $bill), billPayload([
        'tax' => '',
        'tip' => '',
        'items' => [['description' => 'Wine', 'quantity' => 2, 'unit_price' => '12.50']],
    ]))->assertSessionHasNoErrors();

    expect($bill->refresh()->total_cents)->toBe(2500);
    expect($bill->total_cents)->toBe((int) $bill->items()->sum('total_cents'));
});
