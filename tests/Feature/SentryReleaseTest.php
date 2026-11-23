<?php

test('pages carry the release so browser errors are filed with server ones', function () {
    config(['sentry.release' => 'payup@0.1.0+56a47f2']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<meta name="sentry-release" content="payup@0.1.0+56a47f2">', escape: false);
});

test('pages carry no release when none is known', function () {
    config(['sentry.release' => null]);

    $this->get(route('home'))
        ->assertOk()
        ->assertDontSee('sentry-release', escape: false);
});

test('the release comes from the VERSION file', function () {
    expect(config('sentry.release'))
        ->toStartWith('payup@'.trim((string) file_get_contents(base_path('VERSION'))));
});
