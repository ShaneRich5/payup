<?php

use App\Models\Bill;
use App\Models\Recipient;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $this->get(route('recipients.index'))->assertRedirect(route('login'));
});

test('the address book page is displayed', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('recipients.index'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('recipients/index')
            ->has('recipients', 0)
    );
});

test('the address book excludes recipients owned by other users', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Mine']);
    Recipient::factory()->create(['name' => 'Someone else']);

    $response = $this->actingAs($user)->get(route('recipients.index'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('recipients', 1)
            ->where('recipients.0.name', 'Mine')
    );
});

test('the address book reports how many bills each person is on', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bills = Bill::factory()->for($user, 'owner')->count(2)->create();
    $recipient->bills()->attach($bills);

    $response = $this->actingAs($user)->get(route('recipients.index'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page->where('recipients.0.bill_count', 2)
    );
});

test('someone is added to the address book directly', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('recipients.store'), [
        'name' => 'Alex',
        'email' => 'alex@example.com',
        'phone' => '+15551234567',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $recipient = Recipient::sole();

    expect($recipient->owner_id)->toBe($user->id);
    expect($recipient->name)->toBe('Alex');
    expect($recipient->email)->toBe('alex@example.com');
    expect($recipient->phone)->toBe('+15551234567');
});

test('a name is trimmed before it is stored', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('recipients.store'), ['name' => '  Alex  '])
        ->assertSessionHasNoErrors();

    expect(Recipient::sole()->name)->toBe('Alex');
});

test('a recipient requires a name', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('recipients.store'), []);

    $response->assertInvalid(['name']);
    $this->assertDatabaseCount('recipients', 0);
});

test('two recipients owned by the same user cannot share a name', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);

    $response = $this->actingAs($user)->post(route('recipients.store'), ['name' => 'Alex']);

    $response->assertInvalid(['name' => 'You already have someone by that name.']);
    $this->assertDatabaseCount('recipients', 1);
});

test('a recipient is updated', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create(['name' => 'Old name']);

    $response = $this->actingAs($user)->patch(route('recipients.update', $recipient), [
        'name' => 'New name',
        'email' => 'new@example.com',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $recipient->refresh();

    expect($recipient->name)->toBe('New name');
    expect($recipient->email)->toBe('new@example.com');
});

test('a recipient keeps its own name when renamed, even on bills it is already on', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'owner')->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create(['name' => 'Old name']);
    $bill->recipients()->attach($recipient);

    $this->actingAs($user)->patch(route('recipients.update', $recipient), ['name' => 'New name'])
        ->assertSessionHasNoErrors();

    expect($bill->recipients()->sole()->name)->toBe('New name');
});

test('renaming a recipient to a name that already exists is rejected', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Taken']);
    $recipient = Recipient::factory()->for($user, 'owner')->create(['name' => 'Original']);

    $response = $this->actingAs($user)->patch(route('recipients.update', $recipient), ['name' => 'Taken']);

    $response->assertInvalid(['name']);
    expect($recipient->refresh()->name)->toBe('Original');
});

test('a recipient keeps its own name when a different recipient is renamed to match', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);

    $this->actingAs($user)->patch(route('recipients.update', $recipient), ['name' => 'Alex'])
        ->assertSessionHasNoErrors();

    expect($recipient->refresh()->name)->toBe('Alex');
});

test('a recipient belonging to another user cannot be updated', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->create(['name' => 'Untouched']);

    $response = $this->actingAs($user)->patch(route('recipients.update', $recipient), ['name' => 'Hijacked']);

    $response->assertNotFound();
    expect($recipient->refresh()->name)->toBe('Untouched');
});

test('removing a recipient detaches them from every bill they were on', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->for($user, 'owner')->create();
    $bills = Bill::factory()->for($user, 'owner')->count(2)->create();
    $recipient->bills()->attach($bills);

    $response = $this->actingAs($user)->delete(route('recipients.destroy', $recipient));

    $response->assertRedirect();
    $this->assertModelMissing($recipient);
    $this->assertDatabaseCount('bill_recipient', 0);
});

test('a recipient belonging to another user cannot be removed', function () {
    $user = User::factory()->create();
    $recipient = Recipient::factory()->create();

    $response = $this->actingAs($user)->delete(route('recipients.destroy', $recipient));

    $response->assertNotFound();
    $this->assertModelExists($recipient);
});

test('the address book leaves out the owner\'s own entry', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->self()->create();
    $friend = Recipient::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->get(route('recipients.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('recipients', 1)
            ->where('recipients.0.id', $friend->id));
});
