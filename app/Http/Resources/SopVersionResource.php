<?php

namespace App\Http\Resources;

use App\Models\SopVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SopVersion
 */
class SopVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sop_id' => $this->sop_id,
            'version_number' => $this->version_number,
            'content' => $this->content,
            'changelog' => $this->changelog,
            'approval_status' => $this->approval_status?->value,
            'effective_date' => $this->effective_date?->toDateString(),
            'review_due_date' => $this->review_due_date?->toDateString(),
            'rejection_note' => $this->rejection_note,
            'created_by' => $this->created_by,
            'creator' => UserSummaryResource::make($this->whenLoaded('creator')),
            'submitted_at' => $this->submitted_at?->toJSON(),
            'approved_by' => $this->approved_by,
            'approver' => UserSummaryResource::make($this->whenLoaded('approver')),
            'approved_at' => $this->approved_at?->toJSON(),
            'published_at' => $this->published_at?->toJSON(),
            'has_file' => $this->hasFile(),
            'file_name' => $this->file_name,
            'acknowledgements_count' => $this->whenCounted('acknowledgements'),
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
        ];
    }
}
