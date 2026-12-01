<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class AttendanceRecordDetailResource extends AttendanceRecordResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'breaks' => AttendanceBreakResource::collection($this->whenLoaded('attendanceBreaks')),
            'applications' => ApplicationResource::collection($this->whenLoaded('applications')),
        ]);
    }
}
