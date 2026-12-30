<?php

namespace App\Http\Resources;

use App\Models\SopAcknowledgement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SopAcknowledgement
 */
class AcknowledgementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sop_version_id' => $this->sop_version_id,
            'user_id' => $this->user_id,
            'user' => UserSummaryResource::make($this->whenLoaded('user')),
            'acknowledged_at' => $this->acknowledged_at?->toJSON(),
        ];
    }
}
