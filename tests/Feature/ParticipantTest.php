<?php

use App\Models\Bill;
use App\Models\Participant;
use App\Models\User;

test('guests cannot add or remove participants', function () {
    $bill = Bill::factory()->create();
    $participant = Participant::factory()->for($bill)->create();

    $this->post(route('bills.participants.store', $bill), ['display_name' => 'Alex'])
        ->assertRedirect(route('login'));
    $this->delete(route('bills.participants.destroy', [$bill, $participant]))
        ->assertRedirect(route('login'));

    $this->assertModelExists($participant);
    $this->assertDatabaseCount('participants', 1);
});

test('a guest participant is added to a bill by name', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();

    $response = $this->actingAs($user)
        ->post(route('bills.participants.store', $bill), ['display_name' => 'Alex']);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $participant = $bill->participants()->sole();

    expect($participant->display_name)->toBe('Alex');
    expect($participant->user_id)->toBeNull();
    expect($participant->isGuest())->toBeTrue();
});

test('a participant name is trimmed before it is stored', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();

    $this->actingAs($user)
        ->post(route('bills.participants.store', $bill), ['display_name' => '  Alex  '])
        ->assertSessionHasNoErrors();

    expect($bill->participants()->sole()->display_name)->toBe('Alex');
});

test('a participant requires a name', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();

    $response = $this->actingAs($user)
        ->post(route('bills.participants.store', $bill), ['display_name' => '']);

    $response->assertInvalid(['display_name']);
    $this->assertDatabaseCount('participants', 0);
});

test('two participants on one bill cannot share a name', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    Participant::factory()->for($bill)->create(['display_name' => 'Alex']);

    $response = $this->actingAs($user)
        ->post(route('bills.participants.store', $bill), ['display_name' => 'Alex']);

    $response->assertInvalid([
        'display_name' => 'Someone on this bill already goes by that name.',
    ]);
    $this->assertDatabaseCount('participants', 1);
});

test('a name differing only by surrounding spaces is still a duplicate', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    Participant::factory()->for($bill)->create(['display_name' => 'Alex']);

    $response = $this->actingAs($user)
        ->post(route('bills.participants.store', $bill), ['display_name' => ' Alex ']);

    $response->assertInvalid(['display_name']);
    $this->assertDatabaseCount('participants', 1);
});

test('the same name may appear on two different bills', function () {
    $user = User::factory()->create();
    $first = Bill::factory()->for($user, 'organizer')->create();
    $second = Bill::factory()->for($user, 'organizer')->create();
    Participant::factory()->for($first)->create(['display_name' => 'Alex']);

    $this->actingAs($user)
        ->post(route('bills.participants.store', $second), ['display_name' => 'Alex'])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseCount('participants', 2);
});

test('a participant is removed from a bill', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    $participant = Participant::factory()->for($bill)->create();

    $response = $this->actingAs($user)
        ->delete(route('bills.participants.destroy', [$bill, $participant]));

    $response->assertRedirect();
    $this->assertModelMissing($participant);
});

test('participants cannot be added to a bill organized by someone else', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();

    $this->actingAs($user)
        ->post(route('bills.participants.store', $other), ['display_name' => 'Intruder'])
        ->assertNotFound();

    $this->assertDatabaseCount('participants', 0);
});

test('participants cannot be removed from a bill organized by someone else', function () {
    $user = User::factory()->create();
    $other = Bill::factory()->create();
    $participant = Participant::factory()->for($other)->create();

    $this->actingAs($user)
        ->delete(route('bills.participants.destroy', [$other, $participant]))
        ->assertNotFound();

    $this->assertModelExists($participant);
});

test('a participant belonging to another bill cannot be removed through this one', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    $otherBill = Bill::factory()->for($user, 'organizer')->create();
    $participant = Participant::factory()->for($otherBill)->create();

    $this->actingAs($user)
        ->delete(route('bills.participants.destroy', [$bill, $participant]))
        ->assertNotFound();

    $this->assertModelExists($participant);
});

test('participants are removed with the bill they belong to', function () {
    $user = User::factory()->create();
    $bill = Bill::factory()->for($user, 'organizer')->create();
    $participant = Participant::factory()->for($bill)->create();

    $bill->delete();

    $this->assertModelMissing($participant);
});

test('a participant survives the deletion of the account it was linked to', function () {
    $organizer = User::factory()->create();
    $diner = User::factory()->create(['name' => 'Alex']);
    $bill = Bill::factory()->for($organizer, 'organizer')->create();
    $participant = Participant::factory()->for($bill)->forUser($diner)->create();

    $diner->delete();

    expect($participant->refresh()->user_id)->toBeNull();
    expect($participant->display_name)->toBe('Alex');
});
