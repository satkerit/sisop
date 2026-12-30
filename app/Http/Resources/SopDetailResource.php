<?php

namespace App\Http\Resources;

use App\Models\Sop;
use Illuminate\Http\Request;

/**
 * @mixin Sop
 */
class SopDetailResource extends SopResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'versions' => SopVersionResource::collection($this->whenLoaded('versions')),
        ];
    }
}
