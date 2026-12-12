<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user' => new UserResource($this->whenLoaded('user')),
            'date' => $this->date->format('Y-m-d'),
            'clock_in' => $this->clock_in,
            'clock_out' => $this->clock_out,
            'total_time' => $this->dropSeconds($this->total_time),
            'total_break_time' => $this->dropSeconds($this->total_break_time),
            'comment' => $this->comment,
        ];
    }

    /**
     * @param  string|null  $time  an H:i:s (or similar) formatted duration/time string.
     * @return string|null the same value truncated to H:i, or null when $time is null.
     */
    protected function dropSeconds(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }
}
