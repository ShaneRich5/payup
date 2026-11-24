<?php

test('pages link the web app manifest', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', escape: false);
});

test('the manifest opens the app and every icon it names exists', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifest['start_url'])->toBe(parse_url(route('dashboard'), PHP_URL_PATH))
        ->and($manifest['display'])->toBe('standalone')
        ->and(collect($manifest['icons'])->pluck('purpose'))->toContain('any', 'maskable');

    $iconPaths = collect($manifest['icons'])
        ->merge(collect($manifest['shortcuts'])->flatMap(fn (array $shortcut): array => $shortcut['icons']))
        ->pluck('src');

    foreach ($iconPaths as $src) {
        expect(public_path(ltrim($src, '/')))->toBeFile();
    }
});

test('the service worker has an offline page to fall back on', function () {
    expect(file_get_contents(public_path('sw.js')))->toContain("'/offline.html'")
        ->and(public_path('offline.html'))->toBeFile();
});
