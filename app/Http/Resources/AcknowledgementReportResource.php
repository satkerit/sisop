<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Baris laporan acknowledgement: satu pengguna pada versi published aktif.
 *
 * @property array<string, mixed> $resource
 */
class AcknowledgementReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'user_id' => $row['user_id'],
            'name' => $row['name'],
            'email' => $row['email'],
            'department' => $row['department'],
            'status' => $row['status'],
            'acknowledged_at' => $row['acknowledged_at'],
        ];
    }
}
