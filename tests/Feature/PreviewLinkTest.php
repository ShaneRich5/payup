<?php

use App\Models\PaymentMethod;
use App\Models\PreviewLink;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

test('guests cannot create a share link', function () {
    $this->post(route('preview-links.store'), ['amount' => '24.50'])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('preview_links', 0);
});

test('a share link is created from the currently entered amount and description', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('preview-links.store'), [
        'amount' => '24.50',
        'description' => 'Dinner last night',
    ]);

    $response->assertSessionHasNoErrors()->assertRedirect();

    $link = PreviewLink::sole();

    expect($link->user_id)->toBe($user->id);
    expect($link->amount_cents)->toBe(2450);
    expect($link->description)->toBe('Dinner last night');
    expect($link->token)->toHaveLength(40);
});

test('a description is optional', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('preview-links.store'), ['amount' => '10.00'])
        ->assertSessionHasNoErrors();

    expect(PreviewLink::sole()->description)->toBeNull();
});

test('a share link requires a positive amount', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('preview-links.store'), ['amount' => '0']);

    $response->assertInvalid(['amount']);
    $this->assertDatabaseCount('preview_links', 0);
});

test('each generated token is unique', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('preview-links.store'), ['amount' => '10.00']);
    $this->actingAs($user)->post(route('preview-links.store'), ['amount' => '20.00']);

    $tokens = PreviewLink::pluck('token');

    expect($tokens)->toHaveCount(2);
    expect($tokens[0])->not->toBe($tokens[1]);
});

test('the preview page lists the owner\'s share links with their urls', function () {
    $user = User::factory()->create();
    $link = PreviewLink::factory()->for($user)->create([
        'amount_cents' => 1500,
        'description' => 'Coffee',
    ]);

    $response = $this->actingAs($user)->get(route('payment-methods.preview'));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->has('shareLinks', 1)
            ->where('shareLinks.0.amount_cents', 1500)
            ->where('shareLinks.0.description', 'Coffee')
            ->where('shareLinks.0.url', route('preview.show', $link->token))
    );
});

test('the preview page excludes another user\'s share links', function () {
    PreviewLink::factory()->create();

    $response = $this->actingAs(User::factory()->create())
        ->get(route('payment-methods.preview'));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page->has('shareLinks', 0)
    );
});

test('a share link is revoked', function () {
    $user = User::factory()->create();
    $link = PreviewLink::factory()->for($user)->create();

    $response = $this->actingAs($user)->delete(route('preview-links.destroy', $link));

    $response->assertRedirect();
    $this->assertModelMissing($link);
});

test('a share link belonging to another user cannot be revoked', function () {
    $user = User::factory()->create();
    $link = PreviewLink::factory()->create();

    $response = $this->actingAs($user)->delete(route('preview-links.destroy', $link));

    $response->assertNotFound();
    $this->assertModelExists($link);
});

test('the public page is viewable without authentication', function () {
    $user = User::factory()->create(['name' => 'Shane']);
    PaymentMethod::factory()->for($user)->default()->create(['handle' => '@shane']);
    $link = PreviewLink::factory()->for($user)->create([
        'amount_cents' => 4260,
        'description' => 'Tartine Bakery',
    ]);

    $response = $this->get(route('preview.show', $link->token));

    $response->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('preview/show')
            ->where('amount_cents', 4260)
            ->where('description', 'Tartine Bakery')
            ->where('owner_name', 'Shane')
            ->has('paymentMethods', 1)
            ->where('paymentMethods.0.handle', '@shane')
    );
});

test('an unknown token is not found', function () {
    $this->get(route('preview.show', Str::random(40)))->assertNotFound();
});

test('a revoked share link is no longer viewable', function () {
    $link = PreviewLink::factory()->create();
    $token = $link->token;

    $link->delete();

    $this->get(route('preview.show', $token))->assertNotFound();
});

test('the public page only shows the linked owner\'s payment methods', function () {
    $owner = User::factory()->create();
    PaymentMethod::factory()->for($owner)->create();
    PaymentMethod::factory()->create(); // someone else's
    $link = PreviewLink::factory()->for($owner)->create();

    $response = $this->get(route('preview.show', $link->token));

    $response->assertInertia(
        fn (AssertableInertia $page) => $page->has('paymentMethods', 1)
    );
});
