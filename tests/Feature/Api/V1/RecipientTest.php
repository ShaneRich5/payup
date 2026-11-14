<?php

use App\Models\Bill;
use App\Models\Recipient;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('the address book lists only the current user\'s people, with bill counts', function () {
    $user = User::factory()->create();
    $mine = Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);
    $mine->bills()->attach(Bill::factory()->for($user, 'owner')->create());
    Recipient::factory()->create(['name' => 'Someone else']);

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.recipients.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Alex')
        ->assertJsonPath('data.0.bill_count', 1);
});

test('someone is added, renamed, and removed', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $id = $this->postJson(route('api.v1.recipients.store'), ['name' => 'Alex', 'email' => 'alex@example.com'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Alex')
        ->json('data.id');

    $this->patchJson(route('api.v1.recipients.update', $id), ['name' => 'Alexandra'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Alexandra');

    $this->deleteJson(route('api.v1.recipients.destroy', $id))->assertNoContent();

    expect($user->recipients()->count())->toBe(0);
});

test('a duplicate name in the same address book is rejected', function () {
    $user = User::factory()->create();
    Recipient::factory()->for($user, 'owner')->create(['name' => 'Alex']);
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.recipients.store'), ['name' => ' Alex '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

test('another user\'s recipient is a 404 for every action', function () {
    $theirs = Recipient::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.recipients.show', $theirs))->assertNotFound();
    $this->patchJson(route('api.v1.recipients.update', $theirs), ['name' => 'Hijacked'])->assertNotFound();
    $this->deleteJson(route('api.v1.recipients.destroy', $theirs))->assertNotFound();

    expect($theirs->fresh()->name)->not->toBe('Hijacked');
});
