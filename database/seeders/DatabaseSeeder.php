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
     * A few realistic bills for the seeded test user, created through the same
     * action the app uses, so totals are computed the normal way rather than
     * hand-entered here and liable to drift out of sync with real behavior.
     */
    private function seedBills(User $user): void
    {
        $createBill = app(CreateBill::class);

        $tartine = $createBill->handle($user, [
            'title' => 'Tartine Bakery',
            'occurred_on' => now()->subDays(2)->toDateString(),
            'tax' => '3.10',
            'tip' => '7.00',
            'items' => [
                ['description' => 'Morning bun', 'quantity' => 2, 'unit_price' => '5.75', 'modifiers' => []],
                ['description' => 'Latte', 'quantity' => 2, 'unit_price' => '4.50', 'modifiers' => []],
                ['description' => 'Quiche', 'quantity' => 1, 'unit_price' => '12.00', 'modifiers' => []],
            ],
        ]);

        $zuni = $createBill->handle($user, [
            'title' => 'Zuni Cafe',
            'occurred_on' => now()->subWeek()->toDateString(),
            'tax' => '8.16',
            'tip' => '18.00',
            'items' => [
                ['description' => 'Roast chicken for two', 'quantity' => 1, 'unit_price' => '68.00', 'modifiers' => []],
                ['description' => 'Caesar salad', 'quantity' => 1, 'unit_price' => '16.00', 'modifiers' => []],
                ['description' => 'House wine, glass', 'quantity' => 3, 'unit_price' => '14.00', 'modifiers' => []],
            ],
        ]);

        $nopa = $createBill->handle($user, [
            'title' => 'Nopa',
            'occurred_on' => now()->subMonth()->toDateString(),
            'tax' => '0',
            'tip' => '0',
            'items' => [
                [
                    'description' => 'Burger',
                    'quantity' => 3,
                    'unit_price' => '19.50',
                    'modifiers' => [
                        ['description' => 'Extra cheese', 'amount' => '1.50'],
                    ],
                ],
                ['description' => 'Fries', 'quantity' => 2, 'unit_price' => '7.00', 'modifiers' => []],
            ],
        ]);

        // Alex and Jordan repeat across bills to demonstrate that recipients are
        // reused rather than retyped — the same Recipient row gets attached to
        // multiple bills.
        $alex = $user->recipients()->create(['name' => 'Alex', 'phone' => '+15551234567']);
        $jordan = $user->recipients()->create(['name' => 'Jordan']);
        $sam = $user->recipients()->create(['name' => 'Sam', 'email' => 'sam@example.com']);

        $tartine->recipients()->attach([$alex->id, $jordan->id]);
        $zuni->recipients()->attach([$alex->id, $jordan->id, $sam->id]);
        $nopa->recipients()->attach([$sam->id]);
    }
}
