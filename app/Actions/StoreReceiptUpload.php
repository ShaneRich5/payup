<?php

namespace App\Actions;

use App\Models\ReceiptUpload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class StoreReceiptUpload
{
    /**
     * Keep a receipt photo on the private receipts disk, under its uploader's
     * folder and a random name, until a bill claims it.
     */
    public function handle(User $user, UploadedFile $receipt): ReceiptUpload
    {
        $extension = $receipt->extension() ?: 'jpg';

        $path = ReceiptUpload::disk()->putFileAs(
            ReceiptUpload::directoryFor($user),
            $receipt,
            Str::ulid()->toBase32().'.'.$extension,
        );

        if ($path === false) {
            throw new RuntimeException('Could not store the receipt photo.');
        }

        return $user->receiptUploads()->create(['path' => $path]);
    }
}
