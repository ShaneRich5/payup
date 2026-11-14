<?php

namespace App\Http\Resources;

use App\Models\PreviewLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PreviewLink
 */
class PreviewLinkResource extends JsonResource
{
    /**
     * The MVP assumes one currency (see docs/split-math.md). A preview link
     * stores no currency of its own, so it carries the same default a new
     * bill does.
     */
    private const string Currency = 'USD';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => route('preview.show', $this->token),
            'amount_cents' => $this->amount_cents,
            'currency' => self::Currency,
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
