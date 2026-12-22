<?php

use App\Models\Bill;
use App\Models\PaymentRequest;
use App\Models\PreviewLink;
use App\Models\User;
use Illuminate\Support\Str;

test('every response carries the baseline security headers', function () {
    $this->get('/health')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=()');
});

test('api responses carry them too', function () {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY');
});

test('the pay page never leaks its token through the referrer or into caches', function () {
    $owner = User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $paymentRequest = PaymentRequest::factory()->for($bill)->for($owner, 'owner')->create();

    $response = $this->get(route('payment-requests.show', $paymentRequest->token));

    $response->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

test('reporting a payment keeps the stricter referrer policy on its redirect', function () {
    $owner = User::factory()->create();
    $bill = Bill::factory()->for($owner, 'owner')->create();
    $paymentRequest = PaymentRequest::factory()->for($bill)->for($owner, 'owner')->create();

    $this->post(route('payment-requests.report-paid', $paymentRequest->token))
        ->assertRedirect()
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

test('the preview page is treated like the pay page', function () {
    $link = PreviewLink::factory()->for(User::factory())->create();

    $this->get(route('preview.show', $link->token))
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('an unknown token gets the stricter headers too', function () {
    $this->get(route('payment-requests.show', Str::random(40)))
        ->assertNotFound()
        ->assertHeader('Referrer-Policy', 'no-referrer');
});

test('hsts is only sent over https in production', function () {
    $this->get('https://localhost/health')->assertHeaderMissing('Strict-Transport-Security');

    app()['env'] = 'production';

    $this->get('http://localhost/health')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/health')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});
