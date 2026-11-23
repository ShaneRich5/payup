<?php

namespace Database\Factories;

use App\Models\ReceiptUpload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReceiptUpload>
 */
class ReceiptUploadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'path' => 'receipts/'.Str::lower((string) Str::ulid()).'/'.Str::lower((string) Str::ulid()).'.jpg',
        ];
    }
}
