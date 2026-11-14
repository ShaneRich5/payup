<?php

use App\Models\PreviewLink;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('a share link is minted from a dollar amount and returned in cents', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = $this->postJson(route('api.v1.preview-links.store'), [
        'amount' => '12.50',
        'description' => 'Concert tickets',
    ]);

    $link = $user->previewLinks()->sole();

    $response->assertCreated()
        ->assertJsonPath('data.amount_cents', 1250)
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.url', route('preview.show', $link->token));
});

test('an amount with more than two decimals is rejected', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson(route('api.v1.preview-links.store'), ['amount' => '1.005'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('amount');
});

test('the list holds only the user\'s own links', function () {
    $user = User::factory()->create();
    PreviewLink::factory()->for($user)->create();
    PreviewLink::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.preview-links.index'))->assertOk()->assertJsonCount(1, 'data');
});

test('revoking a link deletes it, and another user\'s link is a 404', function () {
    $user = User::factory()->create();
    $mine = PreviewLink::factory()->for($user)->create();
    $theirs = PreviewLink::factory()->create();
    Sanctum::actingAs($user);

    $this->deleteJson(route('api.v1.preview-links.destroy', $theirs))->assertNotFound();
    $this->deleteJson(route('api.v1.preview-links.destroy', $mine))->assertNoContent();

    expect(PreviewLink::find($mine->id))->toBeNull()
        ->and(PreviewLink::find($theirs->id))->not->toBeNull();
});
