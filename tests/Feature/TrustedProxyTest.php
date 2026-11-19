<?php

use Illuminate\Support\Facades\Route;

test('links are https when the proxy in front terminated tls', function () {
    Route::get('/_test/scheme', fn () => url('/'));

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'payup.example.com'])
        ->get('/_test/scheme')
        ->assertOk()
        ->assertSee('https://payup.example.com', false);
});
