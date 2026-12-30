<?php

namespace App\Http\Resources;

use App\Models\Sop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sop
 */
class SopResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sop_code' => $this->sop_code,
            'title' => $this->title,
            'description' => $this->description,
            'category_id' => $this->category_id,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'department_id' => $this->department_id,
            'department' => DepartmentResource::make($this->whenLoaded('department')),
            'current_version_id' => $this->current_version_id,
            'current_version' => SopVersionResource::make($this->whenLoaded('currentVersion')),
            'requires_acknowledgement' => $this->requires_acknowledgement,
            'created_by' => $this->created_by,
            'creator' => UserSummaryResource::make($this->whenLoaded('creator')),
            'versions_count' => $this->whenCounted('versions'),
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
            'deleted_at' => $this->deleted_at?->toJSON(),
        ];
    }
}
