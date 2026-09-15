<?php

namespace Database\Seeders;

use App\Actions\CreateBill;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->seedBills($user);
    }

    /**
     * A ladder of bills for the seeded test user, from a single item with
     * nothing on it to one carrying every kind of adjustment at once. Each
     * title says what that bill exercises, so the list is a tour of the
     * calculation rules rather than three interchangeable receipts.
     *
     * Dates run newest-to-oldest as complexity increases, so the bills index —
     * which sorts by date descending — reads simplest first.
     *
     * All of them go through the same action the app uses, so totals are
     * computed the normal way rather than hand-entered here and liable to drift
     * out of sync with real behavior.
     */
    private function seedBills(User $user): void
    {
        $createBill = app(CreateBill::class);

        // The floor: one item, no tax, no tip, no adjustments, and nobody added
        // yet — the empty state a bill sits in right after it is created.
        $createBill->handle($user, [
            'title' => 'Coffee run — one item, nothing else',
            'occurred_on' => now()->subDay()->toDateString(),
            'tax' => '0',
            'tip' => '0',
            'items' => [
                ['description' => 'Cortado', 'quantity' => 1, 'unit_price' => '4.75', 'modifiers' => []],
            ],
            'modifiers' => [],
        ]);

        // The common case: a few items with flat tax and tip off the receipt.
        $tartine = $createBill->handle($user, [
            'title' => 'Tartine Bakery — tax and tip',
            'occurred_on' => now()->subDays(2)->toDateString(),
            'tax' => '3.10',
            'tip' => '7.00',
            'items' => [
                ['description' => 'Morning bun', 'quantity' => 2, 'unit_price' => '5.75', 'modifiers' => []],
                ['description' => 'Latte', 'quantity' => 2, 'unit_price' => '4.50', 'modifiers' => []],
                ['description' => 'Quiche', 'quantity' => 1, 'unit_price' => '12.00', 'modifiers' => []],
            ],
            'modifiers' => [],
        ]);

        // Adjustments that belong to one person's order rather than the table:
        // an upcharge on one item and a discount on another, both folded into
        // the item's own total.
        $nopa = $createBill->handle($user, [
            'title' => 'Nopa — item modifiers',
            'occurred_on' => now()->subDays(5)->toDateString(),
            'tax' => '4.28',
            'tip' => '11.00',
            'items' => [
                [
                    'description' => 'Burger',
                    'quantity' => 2,
                    'unit_price' => '19.50',
                    'modifiers' => [
                        ['description' => 'Extra cheese', 'amount' => '1.50'],
                        ['description' => 'Add bacon', 'amount' => '3.00'],
                    ],
                ],
                [
                    'description' => 'House salad',
                    'quantity' => 1,
                    'unit_price' => '14.00',
                    'modifiers' => [
                        ['description' => 'No cheese', 'amount' => '-2.00'],
                    ],
                ],
                ['description' => 'Fries', 'quantity' => 2, 'unit_price' => '7.00', 'modifiers' => []],
            ],
            'modifiers' => [],
        ]);

        // A party of five, so the restaurant adds gratuity itself: a percentage
        // of the pre-total, not a flat amount typed in. Note that it is figured
        // before tax, which is what the printed receipt does.
        $zuni = $createBill->handle($user, [
            'title' => 'Zuni Cafe — large-party gratuity',
            'occurred_on' => now()->subWeek()->toDateString(),
            'tax' => '8.16',
            'tip' => '0',
            'items' => [
                ['description' => 'Roast chicken for two', 'quantity' => 1, 'unit_price' => '68.00', 'modifiers' => []],
                ['description' => 'Caesar salad', 'quantity' => 1, 'unit_price' => '16.00', 'modifiers' => []],
                ['description' => 'House wine, glass', 'quantity' => 3, 'unit_price' => '14.00', 'modifiers' => []],
            ],
            'modifiers' => [
                [
                    'name' => 'Large-party gratuity',
                    'calculation_type' => 'percentage',
                    'operation' => 'add',
                    'stage_applied_to' => 'post_total',
                    'value' => '18',
                ],
            ],
        ]);

        // Both stages, one modifier each: a promo taken off the food before
        // anything else, and a flat fee added after.
        $delivery = $createBill->handle($user, [
            'title' => 'Pizza delivery — promo code and delivery fee',
            'occurred_on' => now()->subWeeks(2)->toDateString(),
            'tax' => '3.96',
            'tip' => '6.00',
            'items' => [
                ['description' => 'Large pepperoni', 'quantity' => 2, 'unit_price' => '21.00', 'modifiers' => []],
                ['description' => 'Garlic knots', 'quantity' => 1, 'unit_price' => '8.00', 'modifiers' => []],
            ],
            'modifiers' => [
                [
                    'name' => 'Promo code FIRST10',
                    'calculation_type' => 'percentage',
                    'operation' => 'subtract',
                    'stage_applied_to' => 'pre_total',
                    'value' => '10',
                ],
                [
                    'name' => 'Delivery fee',
                    'calculation_type' => 'fixed',
                    'operation' => 'add',
                    'stage_applied_to' => 'post_total',
                    'value' => '4.99',
                ],
            ],
        ]);

        // Everything at once: item modifiers, both stages, both calculation
        // types, both directions, plus tax and tip. The two post-total
        // percentages are the ones to look at — each is figured against the
        // same pre-total, so they do not compound with each other.
        $osteria = $createBill->handle($user, [
            'title' => 'Osteria — every kind of adjustment',
            'occurred_on' => now()->subMonth()->toDateString(),
            'tax' => '14.85',
            'tip' => '12.00',
            'items' => [
                [
                    'description' => 'Tasting menu',
                    'quantity' => 4,
                    'unit_price' => '55.00',
                    'modifiers' => [
                        ['description' => 'Truffle supplement', 'amount' => '15.00'],
                    ],
                ],
                [
                    'description' => 'Wine pairing',
                    'quantity' => 2,
                    'unit_price' => '45.00',
                    'modifiers' => [],
                ],
                [
                    'description' => 'Birthday dessert',
                    'quantity' => 1,
                    'unit_price' => '14.00',
                    'modifiers' => [
                        ['description' => 'Comped by the kitchen', 'amount' => '-14.00'],
                    ],
                ],
            ],
            'modifiers' => [
                [
                    'name' => 'Restaurant week credit',
                    'calculation_type' => 'fixed',
                    'operation' => 'subtract',
                    'stage_applied_to' => 'pre_total',
                    'value' => '25.00',
                ],
                [
                    'name' => 'Member discount',
                    'calculation_type' => 'percentage',
                    'operation' => 'subtract',
                    'stage_applied_to' => 'pre_total',
                    'value' => '5',
                ],
                [
                    'name' => 'Large-party gratuity',
                    'calculation_type' => 'percentage',
                    'operation' => 'add',
                    'stage_applied_to' => 'post_total',
                    'value' => '20',
                ],
                [
                    'name' => 'Service charge',
                    'calculation_type' => 'percentage',
                    'operation' => 'add',
                    'stage_applied_to' => 'post_total',
                    'value' => '3.5',
                ],
                [
                    'name' => 'Corkage',
                    'calculation_type' => 'fixed',
                    'operation' => 'add',
                    'stage_applied_to' => 'post_total',
                    'value' => '20.00',
                ],
            ],
        ]);

        // Alex and Jordan repeat across bills to demonstrate that recipients are
        // reused rather than retyped — the same Recipient row gets attached to
        // multiple bills. The coffee run is left with nobody on it on purpose,
        // so the "nobody on this bill yet" state is always represented.
        $alex = $user->recipients()->create(['name' => 'Alex', 'phone' => '+15551234567']);
        $jordan = $user->recipients()->create(['name' => 'Jordan']);
        $sam = $user->recipients()->create(['name' => 'Sam', 'email' => 'sam@example.com']);
        $riley = $user->recipients()->create(['name' => 'Riley', 'email' => 'riley@example.com', 'phone' => '+15559876543']);
        $morgan = $user->recipients()->create(['name' => 'Morgan']);

        $tartine->recipients()->attach([$alex->id, $jordan->id]);
        $nopa->recipients()->attach([$alex->id, $sam->id]);
        $zuni->recipients()->attach([$alex->id, $jordan->id, $sam->id]);
        $delivery->recipients()->attach([$jordan->id, $riley->id]);
        $osteria->recipients()->attach([$alex->id, $jordan->id, $sam->id, $riley->id, $morgan->id]);
    }
}
