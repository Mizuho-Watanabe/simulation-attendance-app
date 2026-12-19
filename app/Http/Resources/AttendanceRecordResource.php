<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->whenLoaded('user', function ($user) {
                if (! $user) {
                    return null;
            }   return [
                'id' => $this->user_id,
                'name' => $user->name,
                ];
            }),
            'date' => $this->date,
            'clock_in' => $this->clock_in,
            'clock_out' => $this->clock_out,
            'total_time' => $this->total_time,
            'total_break_time' => $this->total_break_time,
            'comment' => $this->comment,
            'breaks' => $this->whenLoaded('break_times', function ($breakTimes) {
                return collect($breakTimes)->map(function ($breakTime) {
                    return [
                        'id' => $breakTime->id,
                        'break_in' => $breakTime->break_in,
                        'break_out' => $breakTime->break_out,
                    ];
                });
            }),
            'applications' => $this->whenLoaded('applications', function ($applications) {
                return collect($applications)->map(function ($application) {
                    return [
                        'id' => $application->id,
                        'new_clock_in' => $application->new_clock_in,
                        'new_clock_out' => $application->new_clock_out,
                        'applicationComment' => $application->comment,
                    ];
                });
            }),
        ];
    }
}
