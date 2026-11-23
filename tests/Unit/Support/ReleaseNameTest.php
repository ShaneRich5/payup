<?php

use App\Support\ReleaseName;

test('a deploy is named by version and short commit', function () {
    expect(ReleaseName::from("0.1.0\n", '56a47f271e462b3447887d98f5e26eb040a98e0d'))
        ->toBe('payup@0.1.0+56a47f2');
});

test('without a commit the release is the version alone', function (?string $commit) {
    expect(ReleaseName::from('0.1.0', $commit))->toBe('payup@0.1.0');
})->with([
    'not set' => [null],
    'empty' => [''],
]);

test('without a version there is no release', function (?string $version) {
    expect(ReleaseName::from($version, '56a47f2'))->toBeNull();
})->with([
    'no VERSION file' => [null],
    'blank file' => ["  \n"],
]);
