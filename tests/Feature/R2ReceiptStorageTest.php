<?php

use App\Models\ReceiptUpload;
use App\Models\User;
use Aws\CommandInterface;
use Aws\Result;
use GuzzleHttp\Promise\Create;
use Illuminate\Http\UploadedFile;
use Psr\Http\Message\RequestInterface;

/**
 * Point receipt photos at the r2 disk, with a handler standing in for R2's
 * network layer. Every request the S3 client would send is recorded instead.
 *
 * @return ArrayObject<int, RequestInterface>
 */
function recordR2Requests(): ArrayObject
{
    $requests = new ArrayObject;

    config([
        'filesystems.receipts_disk' => 'r2',
        'filesystems.disks.r2.key' => 'r2-key',
        'filesystems.disks.r2.secret' => 'r2-secret',
        'filesystems.disks.r2.bucket' => 'payup-receipts',
        'filesystems.disks.r2.endpoint' => 'https://account-id.r2.cloudflarestorage.com',
        'filesystems.disks.r2.handler' => function (CommandInterface $command, RequestInterface $request) use ($requests) {
            $requests[] = $request;

            return Create::promiseFor(new Result);
        },
    ]);

    return $requests;
}

test('a scanned receipt photo is uploaded to the R2 bucket under its uploader', function () {
    $requests = recordR2Requests();
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertOk();

    $upload = ReceiptUpload::sole();
    $put = collect($requests)->sole(fn (RequestInterface $request): bool => $request->getMethod() === 'PUT');

    expect($put->getUri()->getHost())->toBe('account-id.r2.cloudflarestorage.com')
        ->and($put->getUri()->getPath())->toBe("/payup-receipts/{$upload->path}")
        ->and($upload->path)->toStartWith("receipts/{$user->id}/");
});

test('uploads to R2 carry no checksum headers it would reject', function () {
    $requests = recordR2Requests();

    $this->actingAs(User::factory()->create())->postJson(route('receipt-scans.store'), [
        'receipt' => UploadedFile::fake()->image('receipt.jpg'),
    ])->assertOk();

    $checksumHeaders = collect($requests)
        ->flatMap(fn (RequestInterface $request): array => array_keys($request->getHeaders()))
        ->filter(fn (string $header): bool => str_starts_with(strtolower($header), 'x-amz-checksum-')
            || strtolower($header) === 'x-amz-sdk-checksum-algorithm');

    expect($requests)->not->toBeEmpty()
        ->and($checksumHeaders)->toBeEmpty();
});
