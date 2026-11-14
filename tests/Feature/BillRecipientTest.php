<?php

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\BillItemSplit;
use App\Models\Recipient;
use App\Models\User;

test('guests cannot add or remove people on a bill', function () {
    $bill = Bill::factory()->create();
    $recipient = Recipient::factory()->create();
    $bill->recipients()->attach($recipient);

    $this->post(route('bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertRedirect(route('login'));
    $this->delete(route('bills.recipients.destroy', [$bill, $recipient]))
        ->assertRedirect(route('login'));

    expect($bill->recipients()->count())->toBe(1);
});

test('adding someone new creates a recipient and puts them on the bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $response = $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => 'Alex']);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $recipient = Recipient::sole();

    expect($recipient->owner_id)->toBe($user->id);
    expect($recipient->name)->toBe('Alex');
    expect($bill->recipients()->pluck('recipients.id')->all())->toBe([$recipient->id]);
});

test('a phone number is saved with a new recipient', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), [
            'name' => 'Alex',
            'phone' => '+15551234567',
        ])
        ->assertSessionHasNoErrors();

    $recipient = Recipient::sole();

    expect($recipient->phone)->toBe('+15551234567');
    expect($recipient->isReachable())->toBeTrue();
});

test('a known name is reused instead of creating a second recipient', function () {
    $user = User::factory()->create();
    $first = Bill::factory()->for($user, 'owner')->create();
    $second = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $first), ['name' => 'Alex'])
        ->assertSessionHasNoErrors();
    $this->actingAs($user)
        ->post(route('bills.recipients.store', $second), ['name' => 'Alex'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('recipients', 1);

    $recipient = Recipient::sole();

    expect($recipient->bills()->count())->toBe(2);
});

test('a name is trimmed before it is looked up or stored', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => '  Alex  '])
        ->assertSessionHasNoErrors();

    expect(Recipient::sole()->name)->toBe('Alex');
});

test('a recipient requires a name', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => ''])
        ->assertInvalid(['name']);

    $this->assertDatabaseCount('recipients', 0);
});

test('an invalid email is rejected', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), [
            'name' => 'Alex',
            'email' => 'not-an-email',
        ])
        ->assertInvalid(['email']);

    $this->assertDatabaseCount('recipients', 0);
});

test('the same person cannot be added to one bill twice', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertSessionHasNoErrors();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertInvalid(['name' => 'They are already splitting this bill.']);

    expect($bill->recipients()->count())->toBe(1);
});

test('two users may each have a recipient with the same name', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    Recipient::factory()->for($other, 'owner')->create(['name' => 'Alex']);
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $bill), ['name' => 'Alex'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('recipients', 2);
});

test('removing someone from a bill keeps them in the address book', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);

    $response = $this->actingAs($user)
        ->delete(route('bills.recipients.destroy', [$bill, $recipient]));

    $response->assertRedirect();

    expect($bill->recipients()->count())->toBe(0);
    $this->assertModelExists($recipient);
});

test('removing someone from a bill takes their assigned items with them', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $item = BillItem::factory()->for($bill)->create(['total_cents' => 1000]);
    [$leaving, $staying] = Recipient::factory()->for($user, 'owner')->count(2)->create()->all();
    $bill->recipients()->attach([$leaving->id, $staying->id]);

    $item->splits()->create(['recipient_id' => $leaving->id, 'amount_cents' => 500]);
    $item->splits()->create(['recipient_id' => $staying->id, 'amount_cents' => 500]);

    $this->actingAs($user)
        ->delete(route('bills.recipients.destroy', [$bill, $leaving]))
        ->assertRedirect();

    expect(BillItemSplit::sole()->recipient_id)->toBe($staying->id);
});

test('people cannot be added to a bill owned by someone else', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();

    $this->actingAs($user)
        ->post(route('bills.recipients.store', $other), ['name' => 'Intruder'])
        ->assertNotFound();

    $this->assertDatabaseCount('recipients', 0);
});

test('people cannot be removed from a bill owned by someone else', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();
    $recipient = Recipient::factory()->create();
    $other->recipients()->attach($recipient);

    $this->actingAs($user)
        ->delete(route('bills.recipients.destroy', [$other, $recipient]))
        ->assertNotFound();

    expect($other->recipients()->count())->toBe(1);
});

test('a recipient who is not on this bill cannot be removed through it', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->delete(route('bills.recipients.destroy', [$bill, $recipient]))
        ->assertNotFound();

    $this->assertModelExists($recipient);
});

test('deleting a bill detaches its people but keeps them', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bill->recipients()->attach($recipient);

    $bill->delete();

    $this->assertModelExists($recipient);
    $this->assertDatabaseCount('bill_recipient', 0);
});

test('deleting a user removes the recipients they owned', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();

    $user->delete();

    $this->assertModelMissing($recipient);
});

test('the owner can add themselves to a bill, reusing the same entry on every bill', function () {
    $user = User::factory()->create(['name' => 'Shane Richards']);
    [$first, $second] = Bill::factory()->for($user, 'owner')->count(2)->create()->all();

    $this->actingAs($user)->post(route('bills.recipients.store-self', $first))
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($user)->post(route('bills.recipients.store-self', $first));
    $this->actingAs($user)->post(route('bills.recipients.store-self', $second));

    $me = Recipient::where('is_self', true)->sole();

    expect($me->owner_id)->toBe($user->id);
    expect($me->name)->toBe('Shane Richards');
    expect($first->recipients()->pluck('recipients.id')->all())->toBe([$me->id]);
    expect($second->recipients()->pluck('recipients.id')->all())->toBe([$me->id]);
});

test('the owner\'s own entry does not collide with someone saved under the same name', function () {
    $user = User::factory()->create(['name' => 'Alex']);
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);
    $bill = Bill::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->post(route('bills.recipients.store-self', $bill))
        ->assertSessionHasNoErrors();

    expect(Recipient::where('is_self', true)->sole()->name)->toBe('Alex (you)');
});

test('the owner cannot be added to someone else\'s bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->create();

    $this->actingAs($user)->post(route('bills.recipients.store-self', $bill))->assertNotFound();

    $this->assertDatabaseCount('recipients', 0);
});
