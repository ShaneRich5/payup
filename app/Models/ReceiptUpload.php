<?php

namespace App\Models;

use Database\Factories\ReceiptUploadFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A scanned receipt photo waiting for its bill. Scanning happens before the
 * bill is saved, so the photo is kept here, owned by the uploader, until
 * CreateBill moves its path onto the bill. Anything never attached is pruned
 * after a day, file included.
 *
 * @property string $id
 * @property string $user_id
 * @property string $path
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Fillable(['path'])]
class ReceiptUpload extends Model
{
    /** @use HasFactory<ReceiptUploadFactory> */
    use HasFactory, HasUlids, Prunable;

    /**
     * The private disk receipt photos live on. Configurable so production can
     * point it at a mounted volume or S3-compatible storage.
     */
    public static function disk(): Filesystem
    {
        return Storage::disk(config('filesystems.receipts_disk'));
    }

    /**
     * The folder holding every receipt photo a user has uploaded, so their
     * photos can be removed with their account.
     */
    public static function directoryFor(User $user): string
    {
        return "receipts/{$user->id}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Uploads never attached to a bill within a day are abandoned scans.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDay());
    }

    /**
     * The photo goes with the row; nothing else references it.
     */
    protected function pruning(): void
    {
        static::disk()->delete($this->path);
    }
}
