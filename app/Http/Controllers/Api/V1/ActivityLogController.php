<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ActivityLogResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'log_name' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', 'string', 'max:100'],
            'causer_id' => ['nullable', 'integer'],
            'subject_type' => ['nullable', 'string', 'max:255'],
            'subject_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = Activity::query()->with('causer');

        foreach (['log_name', 'event', 'causer_id', 'subject_type', 'subject_id'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filter === 'causer_id' || $filter === 'subject_id'
                    ? (int) $filters[$filter]
                    : $filters[$filter]);
            }
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $logs = $query->orderByDesc('id')->paginate($this->perPage($request));

        return $this->paginated($logs, ActivityLogResource::class, 'Log aktivitas.');
    }
}
